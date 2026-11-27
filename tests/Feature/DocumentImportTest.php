<?php

use App\Jobs\ProcessDocumentImport;
use App\Models\ImportBatch;
use App\Models\OrganizationRole;
use App\Models\OrganizationUser;
use App\Models\QuestionMedia;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
});

function uploadedImportFixture(string $name, ?string $originalName = null): UploadedFile
{
    return new UploadedFile(base_path('tests/Fixtures/document-import/'.$name), $originalName ?? $name, test: true);
}

test('a batch can be corrected and confirmed in parts without duplicating drafts', function () {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $this->actingAs($teacher->user)->post(route('organizations.imports.store', $organization), [
        'document' => uploadedImportFixture('golden-template.rtf'),
    ])->assertRedirect();

    $batch = $organization->imports()->sole();
    [$valid, $missing] = $batch->items()->orderBy('source_order')->get()->all();
    $show = route('organizations.imports.show', [$organization, $batch]);
    $confirm = route('organizations.imports.confirm', [$organization, $batch]);
    $correction = route('organizations.imports.items.update', [$organization, $batch, $missing]);
    $selection = ['id' => $valid->id, 'version' => $valid->version];

    Storage::disk('local')->assertExists($batch->file_path);
    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->component('organizations/imports/show')
        ->where('batch.status', 'preview_ready')
        ->where('items.data.0.answers.0.text', '2')
        ->where('items.data.0.feedback', 'Bilangan genap habis dibagi 2.')
        ->where('items.data.1.answer_key_status', 'missing')
        ->where('items.data.1.status', 'invalid'));

    $this->postJson($confirm, ['items' => [$selection, ['id' => $missing->id, 'version' => $missing->version]]])
        ->assertUnprocessable()->assertJsonValidationErrors('items');
    expect($organization->questions()->count())->toBe(0)
        ->and($valid->fresh()->status)->toBe('parsed');

    $this->from($show)->post($confirm, ['items' => [$selection]])->assertRedirect($show);
    $this->from($show)->post($confirm, ['items' => [$selection]])->assertRedirect($show);
    $draft = $organization->questions()->sole();
    expect($draft->status)->toBe('draft')
        ->and($draft->created_by)->toBe($teacher->user_id)
        ->and($draft->answers()->pluck('fraction')->all())->toBe(['100.00000', '0.00000', '0.00000', '0.00000'])
        ->and($batch->fresh()->status)->toBe('preview_ready');

    $this->get(route('organizations.imports.items.edit', [$organization, $batch, $missing]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('organizations/questions/editor')
            ->where('importItem.id', $missing->id)
            ->where('question.answers.0.fraction', ''));

    $edited = $missing->parsed_payload;
    $edited['version'] = $missing->version;
    $edited['name'] = 'Bilangan positif diperbaiki';
    $edited['answers'][0]['fraction'] = '100';
    $edited['answers'][1]['fraction'] = '0';

    $this->postJson(route('organizations.imports.items.preview', [$organization, $batch, $missing]), $edited)
        ->assertOk()->assertJsonPath('question_text', '<p>Manakah bilangan positif?</p>');
    $this->patch($correction, $edited)->assertRedirect($show);
    $this->patchJson($correction, $edited)->assertUnprocessable()->assertJsonValidationErrors('version');
    $this->postJson($confirm, ['items' => [['id' => $missing->id, 'version' => 1]]])
        ->assertUnprocessable()->assertJsonValidationErrors('version');
    $this->from($show)->post($confirm, ['items' => [['id' => $missing->id, 'version' => 2]]])->assertRedirect($show);

    $this->get(route('organizations.questions.index', $organization))
        ->assertInertia(fn (Assert $page) => $page->has('questions.data', 2));
    $this->get(route('organizations.questions.show', [$organization, $missing->fresh()->question_id]))
        ->assertOk();
    expect($organization->questions()->where('name', 'Bilangan positif diperbaiki')->sole()->status)->toBe('draft')
        ->and($batch->fresh()->status)->toBe('completed_with_warnings');
});

test('imported media stays scoped to the batch and is available with the saved draft', function () {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $peer = OrganizationUser::factory()->for($organization)->create();
    $reviewer = OrganizationUser::factory()->for($organization)->create(['role' => OrganizationRole::Reviewer]);
    $admin = OrganizationUser::factory()->for($organization)->administrator()->create();
    $other = OrganizationUser::factory()->create();
    $unrelatedBatch = ImportBatch::factory()->for($organization)->create(['uploaded_by' => $teacher->user_id]);

    $this->actingAs($teacher->user)->post(route('organizations.imports.store', $organization), [
        'document' => uploadedImportFixture('rich-content.docx'),
    ])->assertRedirect();
    $batch = $organization->imports()->where('original_filename', 'rich-content.docx')->sole();
    $item = $batch->items()->sole();
    $asset = array_key_first($batch->assets);
    $image = route('organizations.imports.image', [$organization, $batch, $asset]);
    $detail = route('organizations.imports.show', [$organization, $batch]);

    $this->get($image)->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->get(route('organizations.imports.show', [$other->organization, $batch]))->assertNotFound();
    $this->get(route('organizations.imports.items.edit', [$organization, $unrelatedBatch, $item]))->assertNotFound();
    $this->actingAs($peer->user)->get($detail)->assertNotFound();
    $this->get($image)->assertNotFound();
    $this->actingAs($reviewer->user)->get($detail)->assertNotFound();
    $this->postJson(route('organizations.imports.store', $organization), [
        'document' => uploadedImportFixture('rich-content.docx'),
    ])->assertForbidden();

    $this->actingAs($admin->user)->get($image)->assertOk();
    $this->actingAs($teacher->user)->from($detail)->post(route('organizations.imports.confirm', [$organization, $batch]), [
        'items' => [['id' => $item->id, 'version' => $item->version]],
    ])->assertRedirect($detail);

    $draft = $organization->questions()->sole();
    $newMedia = QuestionMedia::query()->where('question_id', $draft->id)->sole();
    $mediaUrl = route('organizations.question-media.show', [$organization, $newMedia], absolute: false);
    expect($draft->question_text)->toContain('<strong>Jelaskan data Indonesia — suhu 28 °C.</strong>', '<table>', $mediaUrl)
        ->and($newMedia->id)->not->toBe($asset);
    $this->get($mediaUrl)->assertOk();
    $this->actingAs($peer->user)->get($mediaUrl)->assertNotFound();
});

test('mismatched signatures and non Word archives are rejected before dispatch', function (string $name, string $originalName) {
    Queue::fake();
    $teacher = OrganizationUser::factory()->create();

    $this->actingAs($teacher->user)->postJson(route('organizations.imports.store', $teacher->organization), [
        'document' => uploadedImportFixture($name, $originalName),
    ])->assertUnprocessable()->assertJsonValidationErrors('document');

    expect($teacher->organization->imports()->count())->toBe(0);
    Storage::disk('local')->assertDirectoryEmpty('question-imports');
    Queue::assertNothingPushed();
})->with([
    'RTF renamed to DOCX' => ['golden-template.rtf', 'wrong.docx'],
    'ZIP renamed to DOCX' => ['not-word.docx', 'wrong.docx'],
    'plain text renamed to RTF' => ['plain-text.rtf', 'wrong.rtf'],
]);

test('failed batches can retry and cancelled jobs publish no candidates', function () {
    Queue::fake();
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $upload = route('organizations.imports.store', $organization);
    $this->actingAs($teacher->user)->post($upload, ['document' => uploadedImportFixture('truncated.rtf')])->assertRedirect();
    $first = $organization->imports()->sole();

    Queue::assertPushedOn('imports', ProcessDocumentImport::class);
    $work = fn (ImportBatch $batch, int $generation) => app()->call([new ProcessDocumentImport($batch->id, $generation), 'handle']);
    $work($first, 1);
    expect($first->fresh()->status)->toBe('failed')
        ->and($first->fresh()->error_summary)->toContain('terpotong');

    Storage::disk('local')->put($first->file_path, file_get_contents(base_path('tests/Fixtures/document-import/golden-template.rtf')));
    $this->post(route('organizations.imports.retry', [$organization, $first]))->assertRedirect();
    expect($first->fresh()->generation)->toBe(2);
    $work($first, 1);
    expect($first->fresh()->status)->toBe('queued');

    $work($first, 2);
    $work($first, 2);
    expect($first->fresh()->status)->toBe('preview_ready')
        ->and($first->items()->count())->toBe(2);

    $this->post($upload, ['document' => uploadedImportFixture('golden-template.rtf')])->assertRedirect();
    $second = $organization->imports()->where('original_filename', 'golden-template.rtf')->sole();
    $this->post(route('organizations.imports.cancel', [$organization, $second]))->assertRedirect();
    $work($second, 1);
    expect($second->fresh()->status)->toBe('cancelled')
        ->and($second->items()->count())->toBe(0)
        ->and($organization->questions()->count())->toBe(0);
});

test('rejecting the last item closes the batch with warnings', function () {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $this->actingAs($teacher->user)->post(route('organizations.imports.store', $organization), [
        'document' => uploadedImportFixture('rich-content.rtf'),
    ])->assertRedirect();
    $batch = $organization->imports()->sole();
    $item = $batch->items()->sole();
    $reject = route('organizations.imports.items.reject', [$organization, $batch, $item]);

    $this->postJson($reject, ['version' => $item->version + 1])->assertUnprocessable()->assertJsonValidationErrors('version');
    $this->post($reject, ['version' => $item->version])->assertRedirect();

    expect($item->fresh()->status)->toBe('rejected')
        ->and($batch->fresh()->status)->toBe('completed_with_warnings')
        ->and($organization->questions()->count())->toBe(0);
});

test('AI suggestions require both permissions and never supply the answer key', function () {
    config()->set('document-import.ai', ['url' => 'https://model.example.test/chat', 'key' => 'test-key', 'model' => 'test-model']);
    Http::preventStrayRequests();
    Http::fake(['https://model.example.test/chat' => Http::response([
        'choices' => [['message' => ['content' => json_encode(['ranges' => [
            ['start' => 1, 'end' => 1, 'type' => 'short_answer', 'evidence' => 'Berapakah'],
        ]], JSON_THROW_ON_ERROR)]]],
    ])]);
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $admin = OrganizationUser::factory()->for($organization)->administrator()->create();
    $upload = route('organizations.imports.store', $organization);
    $settings = route('organizations.update', $organization);
    $document = fn () => UploadedFile::fake()->createWithContent('uncertain.rtf', '{\rtf1 Berapakah jumlah siswa pada data guru@example.test?}');

    $this->actingAs($teacher->user)->patchJson($settings, ['name' => $organization->name, 'allow_import_ai' => true])->assertForbidden();
    $this->post($upload, ['document' => $document(), 'allow_ai' => '1'])->assertRedirect();
    Http::assertNothingSent();

    $this->actingAs($admin->user)->patch($settings, ['name' => $organization->name, 'allow_import_ai' => true])->assertRedirect();
    expect($organization->fresh()->allowsImportAi())->toBeTrue();

    $this->actingAs($teacher->user)->post($upload, ['document' => $document()])->assertRedirect();
    Http::assertNothingSent();
    $this->post($upload, ['document' => $document(), 'allow_ai' => '1'])->assertRedirect();

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => str_contains($request['messages'][1]['content'], '[disamarkan]')
        && ! str_contains($request['messages'][1]['content'], 'guru@example.test'));
    $item = $organization->imports()->where('ai_allowed', true)->sole()->items()->sole();
    expect($item->parsed_payload['question_type'])->toBe('short_answer')
        ->and($item->answer_key_status)->toBe('missing')
        ->and($item->status)->toBe('invalid')
        ->and($item->parsed_payload['answers'][0]['answer_text'])->toBe('');
});

test('an AI suggestion without matching evidence preserves the deterministic candidate', function () {
    $url = 'https://model.example.test/chat';
    config()->set('document-import.ai', ['url' => $url, 'key' => 'test-key', 'model' => 'test-model']);
    Http::preventStrayRequests();
    Http::fake([$url => Http::response([
        'choices' => [['message' => ['content' => json_encode(['ranges' => [
            ['start' => 1, 'end' => 3, 'type' => 'true_false', 'evidence' => 'Kutipan yang tidak ada'],
        ]], JSON_THROW_ON_ERROR)]]],
    ])]);
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $organization->update(['settings' => ['allow_import_ai' => true]]);
    $document = UploadedFile::fake()->createWithContent('no-end-marker.rtf', '{\\rtf1 [QUESTION]\\par TYPE: ESSAY\\par Jelaskan sumber data.}');

    $this->actingAs($teacher->user)->post(route('organizations.imports.store', $organization), [
        'document' => $document,
        'allow_ai' => '1',
    ])->assertRedirect();

    Http::assertSentCount(1);
    $batch = $organization->imports()->sole();
    $item = $batch->items()->sole();
    expect($batch->warnings)->toContain('Bantuan struktur AI tidak tersedia atau tidak meyakinkan. Periksa hasil parser.')
        ->and($item->parsed_payload['question_type'])->toBe('essay')
        ->and($item->status)->toBe('needs_review')
        ->and($item->warnings)->toContain('Penanda [END] belum ditulis.');
});
