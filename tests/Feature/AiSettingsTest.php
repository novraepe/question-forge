<?php

use App\Actions\Ai\AiGeneration;
use App\Actions\Ai\AiSettings;
use App\Actions\Ai\ManageAiJobs;
use App\Actions\DocumentImport\RunDocumentImport;
use App\Jobs\ProcessAiGenerationPart;
use App\Models\AiJob;
use App\Models\OrganizationUser;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    config()->set('inertia.ssr.enabled', false);
    config()->set('ai-assistant.provider', 'openai_compatible');
    config()->set('ai-assistant.model', 'server-assistant');
    config()->set('ai-assistant.key', 'test-server-assistant-key');
    config()->set('ai-assistant.base_url', 'https://assistant.example.test/v1');
    config()->set('ai-assistant.daily_organization_jobs', 50);
    config()->set('ai-assistant.daily_user_jobs', 15);
    config()->set('ai-assistant.retention_days', 30);
    config()->set('ai-assistant.allowed_origins', ['https://second.example.test:8443']);
    config()->set('document-import.ai', [
        'url' => 'https://import.example.test/v1/chat/completions',
        'model' => 'server-import',
        'key' => 'test-server-import-key',
    ]);
    Http::preventStrayRequests();
});

function platformAiAdministrator(): User
{
    $user = User::factory()->create();
    $user->forceFill(['is_platform_admin' => true])->save();

    return $user;
}

function assistantSettingsInput(array $changes = []): array
{
    return [
        'provider' => 'openai_compatible',
        'base_url' => 'https://assistant.example.test/v1',
        'model' => 'server-assistant',
        'daily_organization_jobs' => 4,
        'daily_user_jobs' => 2,
        'retention_days' => 2,
        ...$changes,
    ];
}

test('only accounts granted platform access can administer AI settings', function () {
    $organizationAdmin = OrganizationUser::factory()->administrator()->create()->user;
    $edit = route('ai-settings.edit');
    $update = route('ai-settings.update', AiSettings::Assistant);

    $this->get($edit)->assertRedirect(route('login'));
    $this->actingAs($organizationAdmin)->get($edit)->assertForbidden();
    $this->patch($update, assistantSettingsInput())->assertForbidden();
    $this->delete(route('ai-settings.reset', AiSettings::Assistant))->assertForbidden();

    $this->artisan('questionforge:platform-admin', ['email' => $organizationAdmin->email])->assertSuccessful();
    $this->actingAs($organizationAdmin->refresh())->get($edit)
        ->assertInertia(fn (Assert $page) => $page->component('settings/ai')->where('canManageAiSettings', true));
    $this->artisan('questionforge:platform-admin', ['email' => $organizationAdmin->email, '--revoke' => true])->assertSuccessful();
    $this->actingAs($organizationAdmin->refresh())->get($edit)->assertForbidden();
});

test('settings use independent encrypted overrides and reset to server values without exposing keys', function () {
    $admin = platformAiAdministrator();
    $edit = route('ai-settings.edit');
    $assistant = route('ai-settings.update', AiSettings::Assistant);
    $imports = route('ai-settings.update', AiSettings::DocumentImport);
    Log::spy();

    $this->actingAs($admin)->get($edit)
        ->assertDontSee('test-server-assistant-key')->assertDontSee('test-server-import-key')
        ->assertInertia(fn (Assert $page) => $page->where('assistant.has_key', true)->where('assistant.overridden', false));
    $this->patch($assistant, assistantSettingsInput(['api_key' => 'test-cms-assistant-key']))->assertRedirect($edit);
    $this->patch($assistant, assistantSettingsInput(['model' => 'new-assistant', 'api_key' => '']))->assertRedirect($edit);
    $this->patch($imports, [
        'model' => 'new-import', 'url' => 'https://import.example.test/v1/chat/completions', 'api_key' => 'test-cms-import-key',
    ])->assertRedirect($edit);

    $ciphertext = DB::table('ai_settings')->where('section', AiSettings::Assistant)->value('overrides');
    expect($ciphertext)->toBeString()->not->toContain('test-cms-assistant-key');
    $settings = app(AiSettings::class);
    expect($settings->get(AiSettings::Assistant)['key'])->toBe('test-cms-assistant-key');
    $this->get($edit)->assertDontSee('test-cms-assistant-key')->assertDontSee('test-cms-import-key')
        ->assertInertia(fn (Assert $page) => $page
            ->where('assistant.model', 'new-assistant')->where('assistant.daily_user_jobs', 2)
            ->missing('assistant.key')->where('documentImport.model', 'new-import')->missing('documentImport.key'));
    Log::shouldHaveReceived('info')->with('ai_settings.updated', ['section' => AiSettings::Assistant, 'user_id' => $admin->id])->twice();
    $this->delete(route('ai-settings.reset', AiSettings::Assistant))->assertRedirect($edit);
    expect($settings->get(AiSettings::Assistant)['model'])->toBe('server-assistant')
        ->and($settings->get(AiSettings::Assistant)['key'])->toBe('test-server-assistant-key')
        ->and($settings->get(AiSettings::DocumentImport)['model'])->toBe('new-import');
});

test('invalid origins and values are rejected and an API key is never flashed after validation', function () {
    $this->actingAs(platformAiAdministrator());
    $edit = route('ai-settings.edit');
    $update = route('ai-settings.update', AiSettings::Assistant);
    $approved = 'https://second.example.test:8443/v2';

    foreach (['http://assistant.example.test/v1', 'https://second.example.test/v2', 'https://assistant.example.test@wrong.example.test/v1', 'https://assistant.example.test/v1?token=test'] as $url) {
        $this->patchJson($update, assistantSettingsInput(['base_url' => $url, 'api_key' => 'test-typed-key']))->assertJsonValidationErrors('base_url');
    }
    $this->patchJson($update, assistantSettingsInput(['retention_days' => 0, 'daily_user_jobs' => -1]))
        ->assertJsonValidationErrors(['retention_days', 'daily_user_jobs']);
    $this->from($edit)->patch($update, assistantSettingsInput(['daily_organization_jobs' => -1, 'api_key' => 'test-typed-key']))
        ->assertRedirect($edit)->assertSessionMissing('_old_input.api_key');
    $this->patchJson($update, assistantSettingsInput(['base_url' => $approved]))->assertJsonValidationErrors('api_key');
    $this->patch($update, assistantSettingsInput(['base_url' => $approved, 'api_key' => 'test-new-destination-key']))->assertRedirect($edit);
    expect(app(AiSettings::class)->get(AiSettings::Assistant)['key'])->toBe('test-new-destination-key');
});

test('the assistant queue rejects endpoint changes and uses rotated credentials for the same destination', function () {
    Queue::fake();
    $admin = platformAiAdministrator();
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    $update = route('ai-settings.update', AiSettings::Assistant);
    $base = 'https://second.example.test:8443/v2';
    $configuration = assistantSettingsInput(['base_url' => $base, 'api_key' => 'test-initial-key']);
    $input = [
        'task' => 'generate', 'subject_id' => $subject->id, 'topic' => 'Bilangan',
        'question_type' => 'essay', 'count' => 1, 'consent' => '1',
    ];

    $this->actingAs($teacher->user)->post(route('organizations.ai.store', $organization), [
        ...$input, 'idempotency_key' => (string) Str::uuid(),
    ])->assertRedirect();
    $this->actingAs($admin)->patch($update, $configuration)->assertRedirect();
    $oldJob = $organization->aiJobs()->sole();
    (new ProcessAiGenerationPart($oldJob->id, 0, 0))->handle(app(AiGeneration::class));
    expect($oldJob->refresh()->error_code)->toBe('configuration_changed');
    Http::assertNothingSent();

    $this->actingAs($teacher->user)->post(route('organizations.ai.store', $organization), [
        ...$input, 'idempotency_key' => (string) Str::uuid(),
    ])->assertRedirect();
    $this->actingAs($admin)->patch($update, [...$configuration, 'api_key' => 'test-rotated-key'])->assertRedirect();
    Http::fake([$base.'/chat/completions' => Http::response([], 401)]);
    $newJob = $organization->aiJobs()->whereKeyNot($oldJob->id)->sole();
    (new ProcessAiGenerationPart($newJob->id, 0, 0))->handle(app(AiGeneration::class));
    expect($newJob->refresh()->error_code)->toBe('authentication');
    Http::assertSent(fn (Request $request): bool => $request->url() === $base.'/chat/completions'
        && $request->hasHeader('Authorization', 'Bearer test-rotated-key'));
    expect(app(ManageAiJobs::class)->usage($organization, $teacher->user)['user']['limit'])->toBe(2);

    $expired = AiJob::factory()->for($organization)->create([
        'status' => 'completed', 'finished_at' => now()->subDays(3), 'input_payload' => ['example' => true],
    ]);
    $this->artisan('questionforge:ai:prune')->assertSuccessful();
    expect($expired->refresh()->input_payload)->toBeNull();
});

test('import without the queued destination uses deterministic parsing and new uploads use CMS settings', function () {
    Queue::fake();
    Storage::fake('local');
    $admin = platformAiAdministrator();
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $organization->update(['settings' => ['allow_import_ai' => true]]);
    $upload = route('organizations.imports.store', $organization);
    $document = fn (): UploadedFile => UploadedFile::fake()->createWithContent('uncertain.rtf', '{\rtf1 Berapakah jumlah siswa?}');

    $this->actingAs($teacher->user)->post($upload, ['document' => $document(), 'allow_ai' => '1'])->assertRedirect();
    $oldBatch = $organization->imports()->sole();
    $endpoint = 'https://second.example.test:8443/import/chat';
    $this->actingAs($admin)->patch(route('ai-settings.update', AiSettings::DocumentImport), [
        'url' => $endpoint, 'model' => 'new-import', 'api_key' => 'test-new-import-key',
    ])->assertRedirect();
    Http::fake([$endpoint => Http::response([], 401)]);
    app(RunDocumentImport::class)->handle($oldBatch->id, $oldBatch->generation);
    expect($oldBatch->refresh()->items()->count())->toBeGreaterThan(0);
    Http::assertNothingSent();

    $this->actingAs($teacher->user)->post($upload, ['document' => $document(), 'allow_ai' => '1'])->assertRedirect();
    $newBatch = $organization->imports()->whereKeyNot($oldBatch->id)->sole();
    app(RunDocumentImport::class)->handle($newBatch->id, $newBatch->generation);
    Http::assertSent(fn (Request $request): bool => $request->url() === $endpoint
        && $request->hasHeader('Authorization', 'Bearer test-new-import-key'));
});
