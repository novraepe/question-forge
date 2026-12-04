<?php

use App\Actions\DocumentImport\ParseDocument;
use App\Actions\DocumentImport\RtfExtractor;
use App\Models\AiJob;
use App\Models\AiTask;
use App\Models\OrganizationUser;

test('generated AI questions download as an editable RTF with separate answers and safely encoded text', function () {
    $teacher = OrganizationUser::factory()->create();
    $essay = essayDraft();
    $build = fn (string $type, array $changes): array => [
        'draft' => [...$essay, 'question_type' => $type, ...$changes], 'warnings' => [], 'errors' => [],
    ];
    $choices = array_map(fn (int $i): array => ['answer_json' => editorDocument("Opsi {$i}"), 'fraction' => $i === 5 ? '100' : '0'], range(1, 5));
    $job = AiJob::factory()->for($teacher->organization)->create([
        'user_id' => $teacher->user_id,
        'status' => 'completed',
        'input_payload' => ['context' => ['count' => 7]],
        'output_payload' => ['candidates' => [
            $build('multiple_choice_single', [
                'name' => 'Kafe café 😀',
                'content_json' => editorDocument('Tentukan {x} dari C:\folder \pict.'),
                'answers' => $choices,
            ]),
            $build('multiple_choice_multiple', [
                'name' => 'Pilih lebih dari satu',
                'answers' => [
                    ['answer_json' => editorDocument('Pertama'), 'fraction' => '60'],
                    ['answer_json' => editorDocument('Kedua'), 'fraction' => '40'],
                ],
            ]),
            $build('true_false', ['name' => 'Pernyataan', 'config' => ['correct_answer' => false]]),
            $build('short_answer', [
                'name' => 'Isi singkat', 'answers' => [['answer_text' => 'Jawaban singkat', 'fraction' => '100']],
            ]),
            $build('matching', [
                'name' => 'Pasangkan', 'config' => ['matching_pairs' => [
                    ['left' => 'Satu', 'right' => 'Satu pasangan'],
                    ['left' => 'Dua', 'right' => 'Dua pasangan'],
                    ['left' => 'Tiga', 'right' => 'Tiga pasangan'],
                ]],
            ]),
            $build('essay', ['name' => 'Esai akhir']),
            [
                ...$build('multiple_choice_single', ['name' => 'Tinjau soal', 'answers' => [
                    ['answer_json' => editorDocument('Benar'), 'fraction' => '100'],
                    ['answer_json' => editorDocument('Salah'), 'fraction' => '0'],
                ]]),
                'warnings' => ['Periksa soal ini.'],
            ],
        ]],
    ]);

    $response = $this->actingAs($teacher->user)->get(route('organizations.ai.download-rtf', [$teacher->organization, $job]))
        ->assertOk()->assertDownload("soal-ai-{$job->id}.rtf")->assertHeader('Content-Type', 'application/rtf')
        ->assertHeader('Cache-Control', 'no-store, private');
    $rtf = $response->streamedContent();
    $file = tmpfile();
    expect($file)->toBeResource();
    try {
        fwrite($file, $rtf);
        $document = (new RtfExtractor)->extract(stream_get_meta_data($file)['uri']);
    } finally {
        fclose($file);
    }

    $text = implode("\n", array_map(app(ParseDocument::class)->plain(...), $document->blocks));
    [$questions, $keys] = explode('Kunci jawaban dan catatan guru', $text);
    expect($rtf)->toStartWith('{\rtf1')->toContain('\page')
        ->and($questions)->toContain('1. Kafe café 😀', 'Tentukan {x} dari C:\folder \pict.', 'Bobot 2.5', 'E. Opsi 5', 'B. Salah', 'A. Tiga pasangan', '7. Tinjau soal')
        ->not->toContain('2. A (60%), B (40%)')
        ->and($keys)->toContain('1. E', '2. A (60%), B (40%)', '3. B. Salah', '4. Jawaban singkat',
            '5. 1–C, 2–B, 3–A', '6. Penilaian manual', '7. A', 'Periksa soal ini.');
});

test('RTF download only exposes available generation output to its requester in the correct organization', function () {
    $teacher = OrganizationUser::factory()->create();
    $other = OrganizationUser::factory()->for($teacher->organization)->create();
    $wrongOrganization = OrganizationUser::factory()->for($teacher->user)->create()->organization;
    $job = AiJob::factory()->for($teacher->organization)->create([
        'user_id' => $teacher->user_id,
        'status' => 'processing',
        'input_payload' => ['context' => ['count' => 1]],
        'output_payload' => ['candidates' => [['draft' => essayDraft(), 'warnings' => [], 'errors' => []]]],
    ]);
    $download = route('organizations.ai.download-rtf', [$teacher->organization, $job]);

    $this->get($download)->assertRedirect(route('login'));
    $this->actingAs($other->user)->get($download)->assertNotFound();
    $this->actingAs($teacher->user)->get(route('organizations.ai.download-rtf', [$wrongOrganization, $job]))->assertNotFound();
    $this->get($download)->assertNotFound();
    $job->update(['status' => 'completed']);
    $this->get($download)->assertOk();
    $job->update(['status' => 'expired']);
    $this->get($download)->assertNotFound();
    $job->update(['task' => AiTask::Rewrite, 'status' => 'completed']);
    $this->get($download)->assertNotFound();
    $job->update(['task' => AiTask::Generate, 'output_payload' => null]);
    $this->get($download)->assertNotFound();
});
