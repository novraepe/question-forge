<?php

use App\Actions\Ai\AiPrompt;
use App\Models\OrganizationRole;
use App\Models\OrganizationUser;
use App\Models\Subject;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function scopedAiInput(Subject $subject): array
{
    return [
        'task' => 'generate',
        'idempotency_key' => (string) Str::uuid(),
        'consent' => true,
        'subject_id' => $subject->id,
        'topics' => [
            ['id' => 1, 'name' => 'VLAN', 'scope' => 'Pemisahan broadcast domain'],
            ['id' => 3, 'name' => 'Routing', 'scope' => 'Pemilihan jalur statis'],
        ],
        'reference' => 'Kutipan manual bersama.',
        'reference_sources' => [
            ['topic_id' => null, 'text' => 'Materi bersama. Kontak guru@example.test'],
            ['topic_id' => 1, 'text' => 'DOCX bahasan VLAN.'],
            ['topic_id' => 3, 'text' => 'PDF bahasan routing.'],
        ],
        'composition' => [
            ['topic_id' => 1, 'question_type' => 'true_false', 'difficulty' => 'easy', 'cognitive_level' => 'lots', 'count' => 2],
            ['topic_id' => 3, 'question_type' => 'essay', 'difficulty' => 'hard', 'cognitive_level' => 'lots', 'count' => 1],
        ],
    ];
}

test('generation scopes references and composition by topic and retries using the same snapshot', function () {
    config()->set([
        'inertia.ssr.enabled' => false,
        'ai-assistant.provider' => 'openai',
        'ai-assistant.model' => 'synthetic-model',
        'ai-assistant.key' => 'synthetic-provider-key',
    ]);
    Http::preventStrayRequests();
    $requests = [];
    $routingAttempts = 0;
    Http::fake(['https://api.openai.com/v1/chat/completions' => function (Request $request) use (&$requests, &$routingAttempts) {
        $context = json_decode($request['messages'][1]['content'], true, flags: JSON_THROW_ON_ERROR);
        $requests[] = $context;
        if ($context['topic'] === 'Routing' && ++$routingAttempts === 1) {
            return Http::response([], 503);
        }

        $questions = [];
        for ($index = 0; $index < $context['count']; $index++) {
            $questions[] = [
                'question_type' => $context['question_type'],
                'name' => $context['topic'].' '.($index + 1),
                'prompt' => 'Tinjau topik '.$context['topic'].'.',
                'answers' => [],
                'correct_answer' => $context['question_type'] === 'true_false' ? true : null,
                'general_feedback' => null,
                'default_mark' => 1,
                'penalty' => 0,
                'difficulty' => $context['difficulty'],
                'bloom_level' => $context['first_question_number'] + $index === 2 ? 'C1' : 'C2',
                'reference_status' => $index === 1 ? 'insufficient' : 'supported',
                'warnings' => [],
            ];
        }

        return Http::response([
            'choices' => [['finish_reason' => 'stop', 'message' => [
                'content' => json_encode(['questions' => $questions], JSON_THROW_ON_ERROR),
                'refusal' => null,
            ]]],
        ]);
    }]);

    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    $input = scopedAiInput($subject);
    $this->actingAs($teacher->user)->post(route('organizations.ai.store', $organization), $input)->assertRedirect()->assertSessionHasNoErrors();
    $job = $organization->aiJobs()->sole();
    expect($job->prompt_version)->toBe(AiPrompt::TopicCompositionVersion)
        ->and($job->status)->toBe('completed_with_warnings')
        ->and($requests[0]['material_scope'])->toBe('Pemisahan broadcast domain')
        ->and($requests[0]['references'])->toBe(['Kutipan manual bersama.', 'Materi bersama. Kontak [disamarkan]', 'DOCX bahasan VLAN.'])
        ->and($requests[2]['material_scope'])->toBe('Pemilihan jalur statis')
        ->and($requests[2]['references'])->toBe(['Kutipan manual bersama.', 'Materi bersama. Kontak [disamarkan]', 'PDF bahasan routing.']);

    $show = route('organizations.ai.show', [$organization, $job]);
    $this->from($show)->post(route('organizations.ai.retry', [$organization, $job]))->assertRedirect($show);
    expect($job->refresh()->status)->toBe('completed')
        ->and($requests[3])->toBe($requests[2])
        ->and($job->output_payload['candidates'][1]['errors'])->toBe([])
        ->and($requests[1]['first_question_number'])->toBe(2)
        ->and($job->getRawOriginal('input_payload'))->not->toContain('DOCX bahasan VLAN.');

    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('job.progress.rows.0.topic', 'VLAN')
        ->where('job.progress.rows.1.topic', 'Routing')
        ->where('job.candidates.2.topic', 'Routing')
        ->where('job.mark_total', 100)
        ->where('job.candidates.0.default_mark', '28.57143')
        ->where('job.candidates.1.default_mark', '14.28571')
        ->where('job.candidates.2.default_mark', '57.14286')
        ->where('job.template_export', ['included' => 3, 'skipped' => 0]));
    $this->from($show)->post(route('organizations.ai.candidates.bulk-draft', [$organization, $job]), [
        'candidate_indices' => [1],
    ])->assertRedirect($show)->assertInertiaFlash('aiBulkDraft.saved', [1]);
    expect($organization->questions()->count())->toBe(1);
});

test('topic and reference limits are validated before any provider request', function () {
    Http::fake();
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    $input = scopedAiInput($subject);
    $input['composition'][1]['topic_id'] = 9;
    $input['reference_sources'][0]['text'] = str_repeat('a', 12_000);
    $input['reference_sources'][1]['topic_id'] = 9;

    $this->actingAs($teacher->user)->postJson(route('organizations.ai.store', $organization), $input)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['composition.1.topic_id', 'topics.1.name', 'reference_sources.1.topic_id', 'topics.0.reference']);
    $this->postJson(route('organizations.ai.store', $organization), [...scopedAiInput($subject), 'consent' => false])
        ->assertUnprocessable()->assertJsonValidationErrors('consent');
    Http::assertNothingSent();
    expect($organization->aiJobs()->count())->toBe(0);
});

test('DOCX reference preview extracts text locally before AI consent', function () {
    Http::fake();
    $teacher = OrganizationUser::factory()->create();
    $reviewer = OrganizationUser::factory()->for($teacher->organization)->create(['role' => OrganizationRole::Reviewer]);
    $url = route('organizations.ai.references.preview', $teacher->organization);
    $file = new UploadedFile(base_path('tests/Fixtures/document-import/rich-content.docx'), 'materi.docx', test: true);

    $this->actingAs($reviewer->user)->postJson($url, ['document' => $file])->assertForbidden();
    $this->actingAs($teacher->user)->postJson($url, ['document' => $file])
        ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('truncated', false)
        ->assertJsonPath('text', "[QUESTION]\nTYPE: ESSAY\nNAME: Pengamatan citra\nJelaskan data Indonesia — suhu 28 °C.\nKota | Nilai\n\n[END]")
        ->assertJsonPath('warnings.0', 'Gambar DOCX dilewati saat mengambil teks referensi.');
    $this->postJson($url, ['document' => UploadedFile::fake()->create('large.docx', 5121)])
        ->assertUnprocessable()->assertJsonValidationErrors('document');
    $this->postJson($url, ['document' => UploadedFile::fake()->createWithContent('broken.docx', 'bukan dokumen')])
        ->assertUnprocessable()->assertJsonValidationErrors('document');
    Http::assertNothingSent();
    expect($teacher->organization->aiJobs()->count())->toBe(0);
});

function scopedReferencePdf(string $stream): string
{
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream",
    ];
    $pdf = "%PDF-1.4\n";
    $offsets = [];
    foreach ($objects as $index => $object) {
        $offsets[] = strlen($pdf);
        $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 6\n0000000000 65535 f \n";
    foreach ($offsets as $offset) {
        $pdf .= sprintf("%010d 00000 n \n", $offset);
    }

    return $pdf."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
}

test('PDF reference preview reads text and rejects pages without usable text', function () {
    if (! is_executable('/usr/bin/pdftotext')) {
        $this->markTestSkipped('Poppler is required for live PDF extraction.');
    }
    config()->set('ai-assistant.reference_pdftotext', '/usr/bin/pdftotext');
    Http::fake();
    $teacher = OrganizationUser::factory()->create();
    $url = route('organizations.ai.references.preview', $teacher->organization);

    $this->actingAs($teacher->user)->postJson($url, [
        'document' => UploadedFile::fake()->createWithContent('materi.pdf', scopedReferencePdf('BT /F1 16 Tf 40 700 Td (Routing statis) Tj ET')),
    ])->assertOk()->assertJsonPath('text', 'Routing statis');
    $this->postJson($url, [
        'document' => UploadedFile::fake()->createWithContent('pindai.pdf', scopedReferencePdf('0 0 300 300 re f')),
    ])->assertUnprocessable()->assertJsonValidationErrors('document');
    $this->postJson($url, [
        'document' => UploadedFile::fake()->createWithContent('rusak.pdf', "%PDF-1.4\nrusak"),
    ])->assertUnprocessable()->assertJsonValidationErrors('document');
    Http::assertNothingSent();
});
