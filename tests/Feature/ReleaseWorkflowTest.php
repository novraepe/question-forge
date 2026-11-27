<?php

use App\Models\OrganizationUser;
use App\Models\Subject;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

test('manual authored imported and reviewed AI questions share one Moodle export', function () {
    Storage::fake('local');
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    $provider = 'https://provider.example.test/v1/chat/completions';
    config()->set([
        'inertia.ssr.enabled' => false,
        'ai-assistant.provider' => 'openai_compatible',
        'ai-assistant.model' => 'pilot-model',
        'ai-assistant.key' => 'synthetic-key',
        'ai-assistant.base_url' => 'https://provider.example.test/v1',
    ]);
    Http::preventStrayRequests();
    Http::fake([$provider => Http::response([
        'choices' => [['finish_reason' => 'stop', 'message' => ['content' => json_encode(['questions' => [[
            'name' => 'Kandidat AI', 'prompt' => 'Sebutkan hasil dua ditambah dua.',
            'answers' => [['text' => '4', 'fraction' => 100, 'feedback' => null]],
            'correct_answer' => null, 'general_feedback' => null, 'default_mark' => 1, 'penalty' => 0,
            'difficulty' => null, 'bloom_level' => null, 'warnings' => [],
        ]]], JSON_THROW_ON_ERROR)]]],
    ])]);

    $this->actingAs($teacher->user)->post(route('organizations.questions.store', $organization), [
        ...essayDraft(), 'name' => 'Soal manual pilot',
    ])->assertRedirect();
    $this->post(route('organizations.imports.store', $organization), [
        'document' => new UploadedFile(base_path('tests/Fixtures/document-import/golden-template.rtf'), 'pilot.rtf', test: true),
    ])->assertRedirect();

    $import = $organization->imports()->sole();
    $item = $import->items()->where('answer_key_status', 'missing')->sole();
    $edited = $item->parsed_payload;
    $edited['name'] = 'Soal impor pilot';
    $edited['version'] = $item->version;
    $edited['answers'][0]['fraction'] = '100';
    $edited['answers'][1]['fraction'] = '0';
    $this->patch(route('organizations.imports.items.update', [$organization, $import, $item]), $edited)->assertRedirect();
    $this->post(route('organizations.imports.confirm', [$organization, $import]), [
        'items' => [['id' => $item->id, 'version' => $item->fresh()->version]],
    ])->assertRedirect();

    $this->post(route('organizations.ai.store', $organization), [
        'task' => 'generate', 'subject_id' => $subject->id, 'idempotency_key' => (string) Str::uuid(),
        'topic' => 'Penjumlahan', 'question_type' => 'short_answer', 'count' => 1, 'consent' => '1',
    ])->assertRedirect();
    $ai = $organization->aiJobs()->sole();
    $this->post(route('organizations.ai.candidates.store', [$organization, $ai, 0]), [
        ...$ai->output_payload['candidates'][0]['draft'], 'name' => 'Soal AI pilot',
    ])->assertRedirect();

    $this->post(route('organizations.exports.store', $organization), ['mode' => 'filter'])
        ->assertRedirect();

    Http::assertSentCount(1);
    $export = $organization->exportJobs()->sole();
    expect($export->status)->toBe('completed_with_warnings')
        ->and($export->question_count)->toBe(3)
        ->and($organization->questions()->where('status', 'draft')->count())->toBe(3);
    $xml = new DOMDocument;
    $response = $this->get(route('organizations.exports.download', [$organization, $export]))->assertOk();
    expect($xml->loadXML($response->streamedContent(), LIBXML_NONET))->toBeTrue();
    $xpath = new DOMXPath($xml);
    expect($xpath->evaluate('string(//question[@type="essay"]/name/text)'))->toBe('Soal manual pilot')
        ->and($xpath->evaluate('string(//question[@type="multichoice"]/name/text)'))->toBe('Soal impor pilot')
        ->and($xpath->evaluate('string(//question[@type="shortanswer"]/name/text)'))->toBe('Soal AI pilot');
});
