<?php

use App\Actions\DocumentImport\ExtractDocument;
use App\Actions\DocumentImport\ParseDocument;
use App\Models\OrganizationUser;
use App\Models\QuestionType;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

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

test('invalid matching pairs can be corrected without blocking other document questions', function (array $pairs, string $expectedError) {
    Storage::fake('local');
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $source = <<<'RTF'
        {\rtf1\ansi
        [QUESTION]\par
        TYPE: MATCHING\par
        Jodohkan perangkat sesuai fungsi.\par
        %PAIRS%
        [END]\par
        [QUESTION]\par
        TYPE: ESSAY\par
        Jelaskan fungsi jaringan sekolah.\par
        [END]\par
        }
        RTF;
    $source = str_replace('%PAIRS%', implode('', array_map(fn (string $pair): string => 'PAIR: '.$pair."\\par\n", $pairs)), $source);

    $this->actingAs($teacher->user)->post(route('organizations.imports.store', $organization), [
        'document' => UploadedFile::fake()->createWithContent('matching.rtf', $source),
    ])->assertRedirect();
    $batch = $organization->imports()->sole();
    [$matching, $essay] = $batch->items()->orderBy('source_order')->get()->all();
    $confirm = route('organizations.imports.confirm', [$organization, $batch]);
    $show = route('organizations.imports.show', [$organization, $batch]);
    $itemRoute = [$organization, $batch, $matching];

    expect($matching->parsed_payload['question_type'])->toBe('matching')
        ->and($matching->errors)->toHaveKey($expectedError)
        ->and($matching->status)->toBe('invalid')
        ->and($essay->status)->toBe('parsed');
    $this->postJson($confirm, ['items' => [$matching->only(['id', 'version'])]])
        ->assertUnprocessable()->assertJsonValidationErrors('items');

    $this->from($show)->post($confirm, ['items' => [$essay->only(['id', 'version'])]])->assertRedirect($show);
    $this->get(route('organizations.imports.items.edit', $itemRoute))->assertInertia(fn (Assert $page) => $page
        ->component('organizations/questions/editor')
        ->where('question.question_type', 'matching')
        ->has('question.config.matching_pairs', max(3, count($pairs))));

    $edited = $matching->parsed_payload;
    $edited['version'] = $matching->version;
    $edited['config']['matching_pairs'] = [
        ['left' => 'Switch', 'right' => 'Menghubungkan perangkat di LAN'],
        ['left' => 'Router', 'right' => 'Menghubungkan beberapa jaringan'],
        ['left' => 'Access point', 'right' => 'Menyediakan akses nirkabel'],
    ];
    $this->postJson(route('organizations.imports.items.preview', $itemRoute), $edited)
        ->assertOk()->assertJsonPath('config_json.matching_pairs', $edited['config']['matching_pairs']);
    $this->patch(route('organizations.imports.items.update', $itemRoute), $edited)->assertRedirect($show);
    $this->from($show)->post($confirm, ['items' => [$matching->fresh()->only(['id', 'version'])]])->assertRedirect($show);
    expect($organization->questions()->count())->toBe(2);
})->with([
    'no pairs' => [[], 'config.matching_pairs'],
    'missing separator or right side' => [['Router', 'Switch | LAN', 'AP | Wi-Fi'], 'config.matching_pairs.0.right'],
    'too few pairs' => [['Router | Antarjaringan', 'Switch | LAN'], 'config.matching_pairs'],
    'too many pairs' => [array_map(fn (int $i): string => "Perangkat {$i} | Fungsi {$i}", range(1, 13)), 'config.matching_pairs'],
    'duplicate statements' => [['Router | Antarjaringan', 'router | LAN', 'AP | Wi-Fi'], 'config.matching_pairs.0.left'],
    'duplicate matches' => [['Router | LAN', 'Switch | lan', 'AP | Wi-Fi'], 'config.matching_pairs.0.right'],
]);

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

test('the downloadable templates import all six examples as drafts', function (string $format) {
    Storage::fake('local');
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $filename = "questionforge-v2.{$format}";
    $download = route('organizations.imports.template', [$organization, $format, 'v' => '2']);

    $this->actingAs($teacher->user)->get(route('organizations.imports.index', $organization))
        ->assertInertia(fn (Assert $page) => $page->where('templateVersion', '2'));
    $response = $this->get($download)->assertDownload($filename)->assertHeader('Cache-Control', 'no-store, private');
    $this->post(route('organizations.imports.store', $organization), [
        'document' => new UploadedFile($response->baseResponse->getFile()->getPathname(), $filename, test: true),
    ])->assertRedirect();
    $batch = $organization->imports()->sole();
    $items = $batch->items()->orderBy('source_order')->get();
    $pairs = [
        ['left' => 'Router', 'right' => 'Menghubungkan jaringan yang berbeda'],
        ['left' => 'Switch', 'right' => 'Meneruskan frame berdasarkan alamat MAC'],
        ['left' => 'Access point', 'right' => 'Menyediakan akses nirkabel ke jaringan'],
    ];

    expect($batch->status)->toBe('preview_ready')
        ->and($items->pluck('parsed_payload.question_type')->all())->toBe(QuestionType::documentImportValues())
        ->and($items->pluck('status')->all())->toBe(array_fill(0, 6, 'parsed'))
        ->and($items[5]->answer_key_status)->toBe('found');

    $show = route('organizations.imports.show', [$organization, $batch]);
    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('items.data.5.prompt', 'Jodohkan setiap perangkat dengan fungsi utamanya.')
        ->where('items.data.5.matching_pairs', $pairs));
    $this->from($show)->post(route('organizations.imports.confirm', [$organization, $batch]), [
        'items' => $items->map->only(['id', 'version'])->all(),
    ])->assertRedirect($show);

    $draft = $organization->questions()->where('question_type', QuestionType::Matching)->sole();
    expect($organization->questions()->where('status', 'draft')->count())->toBe(6)
        ->and($draft->config_json['matching_pairs'])->toBe($pairs)
        ->and($draft->answers()->count())->toBe(0)
        ->and($batch->fresh()->status)->toBe('completed');
})->with(['rtf', 'docx']);
