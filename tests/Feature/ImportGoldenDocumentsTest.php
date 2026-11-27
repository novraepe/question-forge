<?php

use App\Actions\DocumentImport\ExtractDocument;
use App\Actions\DocumentImport\ParseDocument;
use App\Models\OrganizationUser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('both golden formats preserve the observed question data and missing key', function (string $format) {
    Storage::fake('local');
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $filename = "golden-template.{$format}";
    $source = base_path("tests/Fixtures/document-import/{$filename}");
    $expected = json_decode(file_get_contents(base_path('tests/Fixtures/document-import/golden-template.expected.json')), true, flags: JSON_THROW_ON_ERROR)['items'];

    $this->actingAs($teacher->user)->post(route('organizations.imports.store', $organization), [
        'document' => new UploadedFile($source, $filename, test: true),
    ])->assertRedirect();

    $parser = app(ParseDocument::class);
    $batch = $organization->imports()->sole();
    $items = $batch->items()->orderBy('source_order')->get();
    expect($batch->status)->toBe('preview_ready')
        ->and($items)->toHaveCount(count($expected));

    foreach ($expected as $index => $golden) {
        $item = $items[$index];
        $payload = $item->parsed_payload;
        $feedback = $payload['general_feedback_json'];
        $answers = array_map(fn (array $answer): array => [
            'text' => $parser->plain($answer['answer_json']),
            'fraction' => $answer['fraction'] === '' ? null : (int) $answer['fraction'],
        ], $payload['answers']);

        expect($item->source_order)->toBe($golden['source_order'])
            ->and($payload['question_type'])->toBe($golden['question_type'])
            ->and($payload['name'])->toBe($golden['name'])
            ->and($parser->plain($payload['content_json']))->toBe($golden['question_text'])
            ->and($feedback === null ? null : $parser->plain($feedback))->toBe($golden['general_feedback'])
            ->and($item->answer_key_status)->toBe($golden['answer_key_status'])
            ->and($answers)->toBe($golden['answers']);

        if (isset($golden['default_mark'])) {
            expect((int) $payload['default_mark'])->toBe($golden['default_mark']);
        }
    }
})->with(['rtf', 'docx']);

test('literal numbering produces reviewable boundaries and answer labels stay ambiguous', function () {
    $teacher = OrganizationUser::factory()->create();
    Storage::fake('local');
    $source = <<<'RTF'
        {\rtf1\ansi
        1. Pilih satu jawaban.\par
        TYPE: MULTIPLE_CHOICE_SINGLE\par
        A. Pertama\par
        A. Kedua\par
        E. Kelima\par
        ANSWER: A\par
        2) Pilih satu jawaban lainnya.\par
        TYPE: MULTIPLE_CHOICE_SINGLE\par
        A. Satu\par
        E. Lima\par
        Kunci jawaban terpisah: 2. E\par
        }
        RTF;

    $this->actingAs($teacher->user)->post(route('organizations.imports.store', $teacher->organization), [
        'document' => UploadedFile::fake()->createWithContent('numbered.rtf', $source),
    ])->assertRedirect();

    $batch = $teacher->organization->imports()->sole();
    $items = $batch->items()->orderBy('source_order')->get();
    expect($batch->status)->toBe('preview_ready')
        ->and($items->pluck('answer_key_status')->all())->toBe(['ambiguous', 'missing'])
        ->and($items->pluck('status')->all())->toBe(['invalid', 'invalid'])
        ->and($items[0]->warnings)->toContain('Periksa batas soal dari penomoran.')
        ->and($items[1]->raw_content['text'])->toContain('Kunci jawaban terpisah: 2. E');
});

test('rich documents preserve table cells basic formatting and an embedded image', function (string $format) {
    $extractor = app(ExtractDocument::class)->extractor($format);
    $document = $extractor->extract(base_path("tests/Fixtures/document-import/rich-content.{$format}"));
    $parser = app(ParseDocument::class);
    $candidate = $parser->candidate($parser->sections($document->blocks)[0], 1);
    $blocks = $candidate['parsed_payload']['content_json']['content'];

    expect(array_column($blocks, 'type'))->toBe(['paragraph', 'table', 'image'])
        ->and($blocks[0]['content'][0]['marks'])->toBe([['type' => 'bold']])
        ->and($parser->plain($blocks[0]))->toBe('Jelaskan data Indonesia — suhu 28 °C.')
        ->and($parser->plain($blocks[1]))->toBe('Kota | Nilai')
        ->and($document->images[$blocks[2]['attrs']['mediaId']]['mime'])->toBe('image/png');
})->with(['rtf', 'docx']);

test('the downloadable templates create valid candidates for all five types', function (string $format) {
    Storage::fake('local');
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $filename = "questionforge.{$format}";
    $download = route('organizations.imports.template', [$organization, $format]);

    $this->actingAs($teacher->user)->get($download)->assertDownload($filename);
    $this->post(route('organizations.imports.store', $organization), [
        'document' => new UploadedFile(resource_path('templates/import/'.$filename), $filename, test: true),
    ])->assertRedirect();
    $batch = $organization->imports()->sole();

    expect($batch->status)->toBe('preview_ready')
        ->and($batch->items()->orderBy('source_order')->get()->pluck('parsed_payload.question_type')->all())->toBe([
            'multiple_choice_single', 'multiple_choice_multiple', 'true_false', 'short_answer', 'essay',
        ])
        ->and($batch->items()->pluck('status')->all())->toBe(array_fill(0, 5, 'parsed'));
})->with(['rtf', 'docx']);
