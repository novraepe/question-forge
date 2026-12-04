<?php

use App\Actions\Ai\AiConnectionCatalog;
use App\Actions\Ai\AiGeneration;
use App\Actions\Ai\AiSettings;
use App\Actions\Ai\Providers\AiProviders;
use App\Actions\Ai\Providers\AnthropicProvider;
use App\Actions\Ai\Providers\ProviderFailure;
use App\Jobs\ProcessAiGenerationPart;
use App\Models\OrganizationUser;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config()->set([
        'inertia.ssr.enabled' => false,
        'ai-assistant.provider' => 'openai',
        'ai-assistant.model' => 'legacy-model',
        'ai-assistant.key' => 'legacy-test-key',
        'ai-assistant.base_url' => null,
        'ai-assistant.allowed_origins' => ['https://gateway.example.test:8443'],
    ]);
    Http::preventStrayRequests();
    $this->withoutVite();
});

function createCatalogAdmin(): User
{
    $admin = User::factory()->create();
    $admin->forceFill(['is_platform_admin' => true])->save();

    return $admin;
}

function catalogConnectionInput(array $changes = []): array
{
    return [
        'name' => 'Gateway sekolah',
        'provider' => 'openai_compatible',
        'base_url' => 'https://gateway.example.test:8443/v1',
        'api_key' => 'draft-gateway-key',
        'models' => ['manual-model', 'listed-model'],
        'active' => true,
        ...$changes,
    ];
}

function catalogProbeContent(string $content): array
{
    return ['choices' => [['finish_reason' => 'stop', 'message' => ['content' => $content, 'refusal' => null]]]];
}

test('administrators can discover and test unsaved connections without storing credentials', function () {
    $discover = route('ai-settings.connections.discover');
    $probe = route('ai-settings.connections.probe');
    $new = catalogConnectionInput();
    $organizationAdmin = OrganizationUser::factory()->administrator()->create()->user;
    $this->actingAs($organizationAdmin)->postJson($discover, $new)->assertForbidden();
    $this->postJson($probe, [...$new, 'model' => 'manual-model'])->assertForbidden();
    Http::assertNothingSent();

    Http::fake([
        'https://api.openai.com/v1/models' => Http::response(['data' => [['id' => 'openai-listed']]]),
        'https://api.anthropic.com/v1/models*' => Http::sequence()
            ->push(['data' => [['id' => 'claude-a', 'display_name' => 'Claude A']], 'has_more' => true, 'last_id' => 'claude-a'])
            ->push(['data' => [['id' => 'claude-b']], 'has_more' => false]),
        'https://gateway.example.test:8443/v1/models' => Http::response(['upstream_message' => 'raw provider error'], 404),
        'https://gateway.example.test:8443/v1/chat/completions' => Http::sequence()
            ->push(catalogProbeContent('{"ok":true}'))
            ->push(['error' => 'raw credentials error'], 401)
            ->push(catalogProbeContent('{"unexpected":true}'))
            ->push(['error' => 'raw schema error'], 400),
    ]);
    $this->actingAs(createCatalogAdmin());

    $this->postJson($discover, [...$new, 'base_url' => 'https://unapproved.example.test/v1'])
        ->assertUnprocessable()->assertJsonValidationErrors('base_url');
    Http::assertNothingSent();
    $this->postJson($discover, ['provider' => 'openai', 'connection_id' => AiConnectionCatalog::Legacy])
        ->assertOk()->assertJsonPath('models.0.id', 'openai-listed');
    $this->postJson($discover, ['provider' => 'anthropic', 'api_key' => 'draft-claude-key'])
        ->assertOk()->assertJsonPath('models.0.label', 'Claude A')->assertJsonPath('next_cursor', 'claude-a');
    $this->postJson($discover, ['provider' => 'anthropic', 'api_key' => 'draft-claude-key', 'cursor' => 'claude-a'])
        ->assertOk()->assertJsonPath('models.0.id', 'claude-b')->assertJsonPath('next_cursor', null);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'after_id=claude-a')
        && $request->hasHeader('x-api-key', 'draft-claude-key')
        && $request->hasHeader('anthropic-version', AnthropicProvider::ApiVersion));

    $this->postJson($discover, $new)->assertOk()->assertJsonPath('code', 'catalog_unavailable')->assertDontSee('raw provider error');
    $this->postJson($probe, [...$new, 'model' => 'manual-model'])
        ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('ok', true)
        ->assertJsonStructure(['latency_ms'])->assertDontSee('draft-gateway-key');
    $this->postJson($probe, [...$new, 'model' => 'manual-model'])
        ->assertOk()->assertJsonPath('code', 'authentication')->assertDontSee('raw credentials error');
    $this->postJson($probe, [...$new, 'model' => 'manual-model'])
        ->assertOk()->assertJsonPath('code', 'invalid_schema');
    $this->postJson($probe, [...$new, 'model' => 'manual-model'])
        ->assertOk()->assertJsonPath('code', 'request_rejected')->assertDontSee('raw schema error');
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://gateway.example.test:8443/v1/chat/completions'
        && $request->hasHeader('Authorization', 'Bearer draft-gateway-key')
        && $request['model'] === 'manual-model'
        && $request['messages'][1]['content'] === '{}'
        && $request['response_format']['type'] === 'json_schema');
    expect(DB::table('ai_settings')->where('section', 'assistant_catalog')->value('overrides'))->toBeNull();
});

test('selected connections remain bound to every generation part and retry while defaults can change', function () {
    $admin = createCatalogAdmin();
    $edit = route('ai-settings.edit');
    $this->actingAs($admin)->post(route('ai-settings.connections.store'), catalogConnectionInput())
        ->assertRedirect($edit)->assertSessionHasNoErrors();
    $this->post(route('ai-settings.connections.store'), catalogConnectionInput([
        'name' => 'Provider utama', 'provider' => 'openai', 'api_key' => 'new-openai-key', 'models' => ['main-model'],
    ]))->assertRedirect($edit)->assertSessionHasNoErrors();
    [$gateway, $primary] = array_column(app(AiConnectionCatalog::class)->forPage()['connections'], 'id');
    $catalog = DB::table('ai_settings')->where('section', 'assistant_catalog')->value('overrides');
    expect($catalog)->toBeString()->not->toContain('draft-gateway-key');

    $this->patch(route('ai-settings.connections.default'), ['connection_id' => $primary, 'model' => 'main-model'])->assertRedirect($edit);
    $this->get($edit)->assertDontSee('draft-gateway-key')->assertDontSee('new-openai-key')
        ->assertInertia(fn (Assert $page) => $page->where('catalog.default.model', 'main-model')->has('catalog.options', 4));

    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    $input = [
        'task' => 'generate',
        'consent' => true,
        'idempotency_key' => (string) Str::uuid(),
        'subject_id' => $subject->id,
        'topic' => 'Jaringan',
        'composition' => [
            ['question_type' => 'essay', 'count' => 2, 'difficulty' => 'easy', 'cognitive_level' => 'lots'],
            ['question_type' => 'true_false', 'count' => 1, 'difficulty' => 'easy', 'cognitive_level' => 'lots'],
        ],
        'ai_connection_id' => $gateway,
        'ai_model' => 'manual-model',
    ];
    Queue::fake();
    $store = route('organizations.ai.store', $organization);
    $this->actingAs($teacher->user)->get(route('organizations.ai.index', $organization))
        ->assertDontSee('https://gateway.example.test:8443')->assertDontSee('draft-gateway-key')
        ->assertInertia(fn (Assert $page) => $page->where('provider.model', 'main-model')->has('modelOptions', 4));
    $this->postJson($store, [...$input, 'ai_model' => 'unavailable'])
        ->assertUnprocessable()->assertJsonValidationErrors('ai_model');
    $this->post($store, $input)->assertRedirect()->assertSessionHasNoErrors();
    $job = $organization->aiJobs()->sole();
    expect($job->model)->toBe('manual-model')->and($job->input_payload['ai_connection'])->toBe($gateway);

    $endpoint = 'https://gateway.example.test:8443/v1/chat/completions';
    $sent = [];
    Http::fake([$endpoint => function (Request $request) use (&$sent) {
        $context = json_decode($request['messages'][1]['content'], true, flags: JSON_THROW_ON_ERROR);
        $sent[] = [$request['model'], $request->header('Authorization')[0], $context['question_type']];
        if (count($sent) === 2) {
            return Http::response(['error' => 'bad result'], 400);
        }
        $questions = array_map(fn (int $n): array => [
            'question_type' => $context['question_type'], 'name' => "Soal {$n}", 'prompt' => "Pertanyaan {$n}",
            'answers' => [], 'correct_answer' => $context['question_type'] === 'true_false' ? true : null,
            'general_feedback' => null, 'default_mark' => 1, 'penalty' => 0, 'difficulty' => 'easy',
            'bloom_level' => 'C2', 'warnings' => [],
        ], range(1, $context['count']));

        return Http::response(catalogProbeContent(json_encode(['questions' => $questions], JSON_THROW_ON_ERROR)));
    }]);
    $handler = app(AiGeneration::class);
    (new ProcessAiGenerationPart($job->id, 0, 0))->handle($handler);
    (new ProcessAiGenerationPart($job->id, 1, 0))->handle($handler);
    expect($job->refresh()->status)->toBe('completed_with_warnings');

    $this->actingAs($admin)->patch(route('ai-settings.connections.default'), ['connection_id' => null, 'model' => null])->assertRedirect($edit);
    $this->patch(route('ai-settings.connections.update', $gateway), catalogConnectionInput([
        'api_key' => 'rotated-gateway-key',
    ]))->assertRedirect($edit);
    $this->actingAs($teacher->user)->post(route('organizations.ai.retry', [$organization, $job]))->assertRedirect();
    (new ProcessAiGenerationPart($job->id, 1, 1))->handle($handler);
    expect($job->refresh()->status)->toBe('completed')
        ->and($sent)->toBe([
            ['manual-model', 'Bearer draft-gateway-key', 'essay'],
            ['manual-model', 'Bearer draft-gateway-key', 'true_false'],
            ['manual-model', 'Bearer rotated-gateway-key', 'true_false'],
        ]);

    $this->post($store, [...$input, 'idempotency_key' => (string) Str::uuid()])->assertRedirect();
    $later = $organization->aiJobs()->latest()->latest('id')->firstOrFail();
    $this->actingAs($admin)->patch(route('ai-settings.connections.update', $gateway), catalogConnectionInput([
        'api_key' => null, 'models' => ['listed-model'],
    ]))->assertRedirect($edit);
    (new ProcessAiGenerationPart($later->id, 0, 0))->handle($handler);
    expect($later->refresh()->generation_parts[0]['error'])->toContain('sudah tidak aktif');
    Http::assertSentCount(3);
});

test('a saved key cannot be reused on a different provider endpoint', function () {
    $edit = route('ai-settings.edit');
    $this->actingAs(createCatalogAdmin())->post(route('ai-settings.connections.store'), catalogConnectionInput())->assertRedirect($edit);
    $id = app(AiConnectionCatalog::class)->forPage()['connections'][0]['id'];
    $configuration = app(AiConnectionCatalog::class)->configuration($id, 'manual-model');
    $destination = app(AiSettings::class)->fingerprint(AiSettings::Assistant, $configuration);
    $draft = catalogConnectionInput(['connection_id' => $id, 'api_key' => null, 'base_url' => 'https://gateway.example.test:8443/v2']);
    $this->postJson(route('ai-settings.connections.probe'), [...$draft, 'model' => 'manual-model'])
        ->assertUnprocessable()->assertJsonValidationErrors('api_key');
    $this->patchJson(route('ai-settings.connections.update', $id), $draft)
        ->assertUnprocessable()->assertJsonValidationErrors('api_key');
    $this->patch(route('ai-settings.connections.update', $id), [...$draft, 'api_key' => 'new-endpoint-key'])
        ->assertRedirect($edit)->assertSessionHasNoErrors();
    expect(fn () => app(AiProviders::class)->resolve('openai_compatible', 'manual-model', $destination, connectionId: $id))
        ->toThrow(ProviderFailure::class, 'Tujuan AI telah berubah. Buat permintaan baru.');
    Http::assertNothingSent();
});

test('history offers both copy flows using the snapshot with a different model and a single new job per submission', function () {
    $admin = createCatalogAdmin();
    $this->actingAs($admin)->post(route('ai-settings.connections.store'), catalogConnectionInput())->assertSessionHasNoErrors();
    $gateway = app(AiConnectionCatalog::class)->forPage()['connections'][0]['id'];
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $peer = OrganizationUser::factory()->for($organization)->create();
    $subject = Subject::factory()->for($organization)->create();
    Queue::fake();
    $store = route('organizations.ai.store', $organization);
    $input = [
        'task' => 'generate', 'subject_id' => $subject->id, 'consent' => true,
        'idempotency_key' => (string) Str::uuid(),
        'topics' => [['id' => 2, 'name' => 'Jaringan', 'scope' => 'Fungsi switch']],
        'reference_sources' => [['topic_id' => 2, 'text' => 'Teks referensi asli']],
        'composition' => [['topic_id' => 2, 'question_type' => 'multiple_choice_single', 'count' => 2, 'difficulty' => 'easy', 'cognitive_level' => 'lots', 'option_count' => 5]],
        'mark_rules' => ['easy' => ['C2' => '2.25']],
    ];
    $this->actingAs($teacher->user)->post($store, $input)->assertSessionHasNoErrors();
    $original = $organization->aiJobs()->sole();
    $prefill = route('organizations.ai.index', ['organization' => $organization, 'duplicate' => $original->id]);
    $duplicate = route('organizations.ai.duplicate', [$organization, $original]);
    $request = ['ai_connection_id' => $gateway, 'ai_model' => 'listed-model', 'consent' => true, 'idempotency_key' => (string) Str::uuid()];

    $this->actingAs($peer->user)->get($prefill)->assertNotFound();
    $this->postJson($duplicate, $request)->assertNotFound();
    $this->actingAs($teacher->user)->get($prefill)->assertInertia(fn (Assert $page) => $page
        ->where('duplicateInput.topics.0.scope', 'Fungsi switch')
        ->where('duplicateInput.composition.0.option_count', 5)
        ->where('duplicateInput.reference_sources.0', ['topic_id' => 2, 'text' => 'Teks referensi asli'])
        ->where('duplicateInput.mark_rules.easy.C2', '2.25'))
        ->assertDontSee('legacy-test-key');
    $this->postJson($duplicate, [...$request, 'ai_model' => 'inactive'])->assertJsonValidationErrors('ai_model');
    $this->postJson($duplicate, [...$request, 'consent' => false])->assertJsonValidationErrors('consent');
    $this->post($duplicate, $request)->assertSessionHasNoErrors();
    $copy = $organization->aiJobs()->whereKeyNot($original->id)->sole();
    $this->post($duplicate, $request)->assertRedirect(route('organizations.ai.show', [$organization, $copy]));

    expect($copy->model)->toBe('listed-model')
        ->and($copy->input_payload['ai_connection'])->toBe($gateway)
        ->and($copy->input_payload['reference_sources'])->toBe($original->input_payload['reference_sources'])
        ->and($copy->input_payload['composition'])->toBe($original->input_payload['composition'])
        ->and($copy->input_payload['mark_rules'])->toBe($original->input_payload['mark_rules'])
        ->and($copy->input_payload['mark_total'])->toBe(100)
        ->and($original->refresh()->model)->toBe('legacy-model')
        ->and($organization->aiJobs()->count())->toBe(2);
    Queue::assertPushedTimes(ProcessAiGenerationPart::class, 2);
    $original->update(['status' => 'expired', 'input_payload' => null]);
    $this->postJson($duplicate, [...$request, 'idempotency_key' => (string) Str::uuid()])->assertJsonValidationErrors('ai');
});

test('an explicitly approved HTTP loopback can list and save models without opening other HTTP destinations', function () {
    $this->actingAs(createCatalogAdmin());
    $local = 'http://127.0.0.1:20128';
    $connection = catalogConnectionInput(['base_url' => $local.'/v1']);
    $discover = route('ai-settings.connections.discover');

    config()->set('ai-assistant.base_url', $local.'/v1');
    config()->set('ai-assistant.allowed_origins', ['https://127.0.0.1:20128']);
    $this->postJson($discover, $connection)->assertJsonValidationErrors('base_url');
    Http::assertNothingSent();

    config()->set('ai-assistant.allowed_origins', [
        $local, 'http://192.168.2.120:20128', 'http://localhost:20128',
    ]);
    foreach (['http://192.168.2.120:20128', 'http://localhost:20128', 'http://127.0.0.1:20129'] as $unapproved) {
        $this->postJson($discover, [...$connection, 'base_url' => $unapproved.'/v1'])->assertJsonValidationErrors('base_url');
    }
    $this->patchJson(route('ai-settings.update', 'document_import'), [
        'url' => $local.'/v1', 'model' => 'manual-model', 'api_key' => 'synthetic-local-key',
    ])->assertJsonValidationErrors('url');
    Http::assertNothingSent();

    Http::fake([$local.'/v1/models' => Http::response(['data' => [['id' => 'local-model']]])]);
    $this->postJson($discover, $connection)->assertOk()->assertJsonPath('models.0.id', 'local-model');
    $this->post(route('ai-settings.connections.store'), [...$connection, 'models' => ['local-model']])
        ->assertSessionHasNoErrors();
    Http::assertSent(fn (Request $request): bool => $request->url() === $local.'/v1/models'
        && $request->hasHeader('Authorization', 'Bearer draft-gateway-key'));

    $catalog = app(AiConnectionCatalog::class);
    $saved = $catalog->forPage()['connections'][0];
    expect($catalog->configuration($saved['id'], 'local-model'))->not->toBeNull();
    config()->set('ai-assistant.allowed_origins', []);
    expect($catalog->configuration($saved['id'], 'local-model'))->toBeNull();
});

test('Codex compatible routes receive the exact schema in the prompt and retry consecutive invalid questions together', function () {
    $this->actingAs(createCatalogAdmin())->post(route('ai-settings.connections.store'), catalogConnectionInput([
        'models' => ['cx/gpt-test'],
    ]))->assertSessionHasNoErrors();
    $gateway = app(AiConnectionCatalog::class)->forPage()['connections'][0]['id'];
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    $endpoint = 'https://gateway.example.test:8443/v1/chat/completions';
    $contexts = [];
    Queue::fake();
    Http::fake([$endpoint => function (Request $request) use (&$contexts) {
        $context = json_decode($request['messages'][1]['content'], true, flags: JSON_THROW_ON_ERROR);
        $contexts[] = [$context['first_question_number'], $context['count']];
        $responseSchema = $request['response_format']['json_schema']['schema'];
        expect($request['messages'][0]['content'])
            ->toContain(json_encode($responseSchema, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $question = [
            'question_type' => 'essay', 'name' => 'Soal uji', 'prompt' => 'Jelaskan fungsi buku.', 'answers' => [],
            'correct_answer' => null, 'general_feedback' => null, 'default_mark' => 1, 'penalty' => 0,
            'difficulty' => 'medium', 'bloom_level' => 'C2', 'warnings' => [],
        ];
        $wrong = [...$question, 'question_text' => $question['prompt']];
        unset($wrong['prompt']);
        $questions = count($contexts) === 1 ? [$question, $wrong, $wrong] : [$question, $question];

        return Http::response(catalogProbeContent(json_encode(compact('questions'), JSON_THROW_ON_ERROR)));
    }]);
    $this->actingAs($teacher->user)->post(route('organizations.ai.store', $organization), [
        'task' => 'generate', 'subject_id' => $subject->id, 'consent' => true,
        'idempotency_key' => (string) Str::uuid(), 'ai_connection_id' => $gateway, 'ai_model' => 'cx/gpt-test',
        'topic' => 'Buku', 'composition' => [
            ['question_type' => 'essay', 'count' => 3, 'difficulty' => 'medium', 'cognitive_level' => 'lots'],
        ],
    ])->assertSessionHasNoErrors();
    $job = $organization->aiJobs()->sole();
    $handler = app(AiGeneration::class);
    Queue::pushed(ProcessAiGenerationPart::class)->sole()->handle($handler);

    expect($job->refresh()->validGenerationCount())->toBe(1)
        ->and($job->generation_parts[1]['error'])->toBe('Kolom soal.prompt wajib ada.');
    Queue::assertPushedTimes(ProcessAiGenerationPart::class, 2);
    Queue::pushed(ProcessAiGenerationPart::class)->last()->handle($handler);

    expect($job->refresh()->generationReady())->toBeTrue()->and($contexts)->toBe([[1, 3], [2, 2]]);
});
