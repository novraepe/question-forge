<?php

use App\Actions\DocumentImport\ParseDocument;
use App\Models\AiJob;
use App\Models\AiTask;
use App\Models\OrganizationUser;
use App\Models\Question;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('AI template downloads import all six original types with their answer data', function (string $format, string $mime) {
    Storage::fake('local');
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $edited = Question::factory()->for($organization)->for($teacher->user, 'author')->create(['name' => 'Versi yang telah disunting']);

    $draft = static fn (string $type, array $changes = []): array => [
        'draft' => [
            ...essayDraft(),
            'name' => $type,
            'question_type' => $type,
            ...$changes,
        ],
        'warnings' => [],
        'errors' => [],
    ];
    $options = static fn (array $fractions): array => array_map(fn (int $index, string $fraction): array => [
        'answer_json' => editorDocument('Opsi '.('ABCDE'[$index])),
        'fraction' => $fraction,
    ], array_keys($fractions), $fractions);

    $pairs = [
        ['left' => 'A | B', 'right' => 'Koneksi café'],
        ['left' => 'Perangkat kedua', 'right' => 'C:\network | lab'],
        ['left' => 'Perangkat ketiga', 'right' => 'Tujuan 3'],
    ];
    $markers = ['Tentukan {x} dari C:\folder \pict. 😀', '[END]', 'ANSWER: bagian dari soal', 'A. Baris biasa', '\baris terakhir', 'FRACTIONS: bagian dari soal'];
    $prompt = ['type' => 'doc', 'content' => array_map(fn (string $line): array => editorDocument($line)['content'][0], $markers)];
    $multiple = $options(['60', '40', '-10', '0']);
    $multiple[0]['answer_json'] = ['type' => 'doc', 'content' => [
        editorDocument('Opsi A')['content'][0],
        editorDocument('B. Bagian opsi A')['content'][0],
        editorDocument('[QUESTION]')['content'][0],
    ]];
    $short = [
        ['answer_text' => 'C:\network | lab', 'fraction' => '100'],
        ['answer_text' => 'Café', 'fraction' => '50'],
    ];
    $invalid = $draft('true_false', ['name' => 'Tanpa kunci', 'config' => ['correct_answer' => null]]);
    $invalid['errors'] = ['config.correct_answer' => 'Kunci belum diberikan.'];
    $job = AiJob::factory()->for($organization)->create([
        'user_id' => $teacher->user_id,
        'status' => 'processing',
        'input_payload' => ['context' => ['count' => 6]],
        'accepted' => [0 => $edited->id],
        'output_payload' => ['candidates' => [
            0 => $draft('multiple_choice_single', [
                'name' => 'Soal café | C:\network',
                'content_json' => $prompt,
                'general_feedback_json' => editorDocument('ANSWER: ini umpan balik.'),
                'config' => ['shuffle_answers' => false],
                'answers' => $options(['0', '0', '0', '0', '100']),
            ]),
            1 => $invalid,
            2 => $draft('multiple_choice_multiple', ['config' => ['shuffle_answers' => true], 'answers' => $multiple]),
            3 => $draft('true_false', ['config' => ['correct_answer' => false], 'answers' => []]),
            4 => $draft('short_answer', ['config' => ['case_sensitive' => true], 'answers' => $short]),
            5 => $draft('matching', ['config' => ['shuffle_answers' => false, 'matching_pairs' => $pairs], 'answers' => []]),
            7 => $draft('essay'),
        ]],
    ]);

    $this->actingAs($teacher->user)->get(route('organizations.ai.show', [$organization, $job]))
        ->assertInertia(fn (Assert $page) => $page->where('job.package_ready', false));
    $this->get(route('organizations.ai.download-template', [$organization, $job, $format]))->assertNotFound();
    $candidates = $job->output_payload['candidates'];
    unset($candidates[1]);
    $job->update(['status' => 'completed', 'output_payload' => ['candidates' => array_values($candidates)]]);
    $filename = "soal-ai-template-{$job->id}.{$format}";
    $response = $this->get(route('organizations.ai.download-template', [$organization, $job, $format]))
        ->assertOk()->assertDownload($filename)->assertHeader('Content-Type', $mime)->assertHeader('Cache-Control', 'no-store, private');

    $this->post(route('organizations.imports.store', $organization), [
        'document' => UploadedFile::fake()->createWithContent($filename, $response->streamedContent()),
    ])->assertRedirect();
    $batch = $organization->imports()->sole();
    $items = $batch->items()->orderBy('source_order')->get();
    expect($items->pluck('status')->all())->toBe(array_fill(0, 6, 'parsed'))
        ->and($items->pluck('parsed_payload.question_type')->all())->toBe([
            'multiple_choice_single', 'multiple_choice_multiple', 'true_false', 'short_answer', 'matching', 'essay',
        ]);

    $show = route('organizations.imports.show', [$organization, $batch]);
    $this->from($show)->post(route('organizations.imports.confirm', [$organization, $batch]), [
        'items' => $items->map->only(['id', 'version'])->all(),
    ])->assertRedirect($show)->assertSessionHasNoErrors();

    $saved = $batch->items()->orderBy('source_order')->pluck('question_id')
        ->map(fn (string $id): Question => $organization->questions()->findOrFail($id));
    [$single, $multiple, $boolean, $shortAnswer, $matching, $essay] = $saved->all();
    $text = app(ParseDocument::class);
    expect($saved->pluck('status')->all())->toBe(array_fill(0, 6, 'draft'))
        ->and($single->name)->toBe('Soal café | C:\network')
        ->and($text->plain($single->content_json))->toBe(implode("\n", $markers))
        ->and($text->plain($single->general_feedback_json))->toBe('ANSWER: ini umpan balik.')
        ->and($single->default_mark)->toBe('2.50000')
        ->and($single->penalty)->toBe('0.33333')
        ->and($single->difficulty)->toBe('medium')
        ->and($single->bloom_level)->toBe('C3')
        ->and($single->config_json['shuffle_answers'])->toBeFalse()
        ->and($single->answers()->pluck('fraction')->all())->toBe(['0.00000', '0.00000', '0.00000', '0.00000', '100.00000'])
        ->and($text->plain($single->answers()->get()[4]->answer_json))->toBe('Opsi E')
        ->and($text->plain($multiple->answers()->firstOrFail()->answer_json))->toBe("Opsi A\nB. Bagian opsi A\n[QUESTION]")
        ->and($multiple->answers()->pluck('fraction')->all())->toBe(['60.00000', '40.00000', '-10.00000', '0.00000'])
        ->and($boolean->config_json['correct_answer'])->toBeFalse()
        ->and($shortAnswer->config_json['case_sensitive'])->toBeTrue()
        ->and($shortAnswer->answers()->pluck('answer_text')->all())->toBe(array_column($short, 'answer_text'))
        ->and($shortAnswer->answers()->pluck('fraction')->all())->toBe(['100.00000', '50.00000'])
        ->and($matching->config_json)->toBe(['shuffle_answers' => false, 'matching_pairs' => $pairs])
        ->and($essay->answers()->count())->toBe(0);
})->with([
    'RTF' => ['rtf', 'application/rtf'],
    'DOCX' => ['docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
]);

test('only authorized owners can download supported templates for eligible AI results', function () {
    $teacher = OrganizationUser::factory()->create();
    $other = OrganizationUser::factory()->for($teacher->organization)->create();
    $foreign = OrganizationUser::factory()->for($teacher->user)->create()->organization;
    $candidate = ['draft' => essayDraft(), 'warnings' => [], 'errors' => []];
    $job = AiJob::factory()->for($teacher->organization)->create([
        'user_id' => $teacher->user_id,
        'status' => 'completed',
        'input_payload' => ['context' => ['count' => 1]],
        'output_payload' => ['candidates' => [$candidate]],
    ]);
    $download = route('organizations.ai.download-template', [$teacher->organization, $job, 'docx']);

    $this->get($download)->assertRedirect(route('login'));
    $this->actingAs($other->user)->get($download)->assertNotFound();
    $this->actingAs($teacher->user)->get(route('organizations.ai.download-template', [$foreign, $job, 'docx']))->assertNotFound();
    $this->get(route('organizations.ai.download-template', [$teacher->organization, $job, 'pdf']))->assertNotFound();
    $this->get($download)->assertOk();

    $job->update(['status' => 'expired']);
    $this->get($download)->assertNotFound();
    $job->update(['task' => AiTask::Rewrite, 'status' => 'completed']);
    $this->get($download)->assertNotFound();
    $job->update(['task' => AiTask::Generate, 'output_payload' => ['candidates' => [
        [...$candidate, 'errors' => ['content_json' => 'Teks tidak valid.']],
    ]]]);
    $this->get($download)->assertNotFound();
    $this->get(route('organizations.ai.show', [$teacher->organization, $job]))
        ->assertInertia(fn (Assert $page) => $page->where('job.template_export', null));
});

test('explicit template percentages that conflict with the answers require review', function (string $fractions) {
    Storage::fake('local');
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $source = <<<'RTF'
        {\rtf1\ansi
        [QUESTION]\par
        TYPE: MULTIPLE_CHOICE_MULTIPLE\par
        Pilih dua jawaban.\par
        A. Kesatu\par
        B. Kedua\par
        C. Ketiga\par
        ANSWER: A, B\par
        FRACTIONS: {fractions}\par
        [END]\par
        }
        RTF;
    $this->actingAs($teacher->user)->post(route('organizations.imports.store', $organization), [
        'document' => UploadedFile::fake()->createWithContent('fractions.rtf', str_replace('{fractions}', $fractions, $source)),
    ])->assertRedirect();
    $batch = $organization->imports()->sole();
    $question = $batch->items()->sole();
    expect($question->answer_key_status)->toBe('ambiguous')
        ->and($question->status)->toBe('invalid')
        ->and($question->parsed_payload['answers'][0]['fraction'])->toBe('');

    $this->postJson(route('organizations.imports.confirm', [$organization, $batch]), [
        'items' => [$question->only(['id', 'version'])],
    ])->assertUnprocessable()->assertJsonValidationErrors('items');
})->with([
    'missing option' => 'A=60, B=40',
    'mismatched key' => 'A=60, B=0, C=40',
    'duplicate entry' => 'A=60, B=40, C=0, C=0',
    'bad precision' => 'A=60, B=40, C=-0.123456',
]);
