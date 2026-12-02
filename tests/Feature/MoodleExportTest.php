<?php

use App\Jobs\ProcessMoodleExport;
use App\Models\OrganizationRole;
use App\Models\OrganizationUser;
use App\Models\Question;
use App\Models\QuestionCategory;
use App\Models\QuestionTag;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function moodleDrafts(string $category, ?string $asset = null): array
{
    $base = [
        ...essayDraft(),
        'category_id' => $category,
        'default_mark' => '2',
        'penalty' => '0.25',
        'general_feedback_json' => editorDocument('Latihan bilangan genap & ganjil.'),
        'difficulty' => null,
        'bloom_level' => null,
    ];
    $single = editorDocument('Bilangan manakah yang kurang dari 3? ]]>');
    $feedback = editorDocument('Benar & tepat.');

    if ($asset !== null) {
        $image = ['type' => 'image', 'attrs' => ['mediaId' => $asset, 'alt' => 'Kotak biru']];
        $single['content'][] = $image;
        $feedback['content'][] = $image;
    }

    return [
        [...$base, 'name' => 'QF Single — ≤ & café', 'question_type' => 'multiple_choice_single',
            'content_json' => $single, 'config' => ['shuffle_answers' => false],
            'answers' => [
                ['answer_json' => editorDocument('2'), 'fraction' => '100', 'feedback_json' => $feedback],
                ['answer_json' => editorDocument('4'), 'fraction' => '0'],
            ],
        ],
        [...$base, 'name' => 'QF Multiple', 'question_type' => 'multiple_choice_multiple',
            'content_json' => editorDocument('Pilih semua bilangan genap.'), 'config' => ['shuffle_answers' => true],
            'answers' => [
                ['answer_json' => editorDocument('2'), 'fraction' => '50', 'feedback_json' => editorDocument('Genap.')],
                ['answer_json' => editorDocument('4'), 'fraction' => '50', 'feedback_json' => editorDocument('Genap.')],
                ['answer_json' => editorDocument('3'), 'fraction' => '-50', 'feedback_json' => editorDocument('Ganjil.')],
            ],
        ],
        [...$base, 'name' => 'QF True False', 'question_type' => 'true_false',
            'content_json' => editorDocument('4 adalah bilangan ganjil.'), 'config' => ['correct_answer' => false],
            'answers' => [
                ['feedback_json' => editorDocument('4 habis dibagi 2.')],
                ['feedback_json' => editorDocument('Benar, 4 bilangan genap.')],
            ],
        ],
        [...$base, 'name' => 'QF Short Answer', 'question_type' => 'short_answer',
            'content_json' => editorDocument('Sebutkan sebuah bilangan yang diterima.'),
            'config' => ['case_sensitive' => true],
            'answers' => [
                ['answer_text' => 'dua', 'fraction' => '100', 'feedback_json' => editorDocument('Benar.')],
                ['answer_text' => 'empat', 'fraction' => '50'],
                ['answer_text' => 'C*', 'fraction' => '100'],
            ],
        ],
        [...$base, 'name' => 'QF Essay', 'default_mark' => '5', 'penalty' => '0',
            'content_json' => editorDocument('Jelaskan perbedaan bilangan genap dan ganjil.'),
            'config' => ['response_format' => 'editor', 'response_required' => true, 'response_field_lines' => 10,
                'attachments' => 1, 'grader_info' => 'Beri nilai berdasarkan definisi dan contoh.'],
        ],
    ];
}

function testMoodleImage(): string
{
    return base64_decode('iVBORw0KGgoAAAANSUhEUgAAACAAAAAgCAIAAAD8GO2jAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAALUlEQVRIiWNUTX7NQEvARFPTRy0YtWDUglELRi0YtWDUAioCAB/xAbN5jxHcAAAAAElFTkSuQmCC', strict: true);
}

test('an authorized category export downloads all five Moodle types with fractions feedback tags and images', function () {
    Storage::fake('local');
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $organization->update(['name' => 'Sekolah Uji']);
    $root = QuestionCategory::factory()->for($organization)->create(['name' => 'Jaringan / Dasar']);
    $category = QuestionCategory::factory()->for($organization)->create(['name' => 'Matematika', 'parent_id' => $root->id]);
    $tag = QuestionTag::factory()->for($organization)->create(['name' => 'qf-moodle']);

    $this->actingAs($teacher->user);
    $upload = $this->postJson(route('organizations.question-media.store', $organization), [
        'image' => UploadedFile::fake()->createWithContent('marker.png', testMoodleImage()),
    ])->assertCreated();

    foreach (moodleDrafts($category->id, $upload->json('id')) as $input) {
        $this->post(route('organizations.questions.store', $organization), $input)->assertRedirect();
        $question = $organization->questions()->where('name', $input['name'])->sole();
        $question->tags()->syncWithPivotValues([$tag->id], ['organization_id' => $organization->id]);
    }
    $outside = Question::factory()->for($organization)->create(['created_by' => $teacher->user_id, 'name' => 'Di luar kategori']);

    $this->post(route('organizations.exports.store', $organization), ['mode' => 'category', 'category_id' => $root->id])
        ->assertRedirect();

    $job = $organization->exportJobs()->sole();
    expect($job->status)->toBe('completed')
        ->and($job->question_count)->toBe(5)
        ->and(array_column($job->selection, 'id'))->not->toContain($outside->id);
    Storage::disk('local')->assertExists($job->file_path);
    $response = $this->get(route('organizations.exports.download', [$organization, $job]))
        ->assertOk()->assertDownload("questionforge-{$job->id}.xml")->assertHeader('Cache-Control', 'no-store, private');
    $xml = new DOMDocument;
    expect($xml->loadXML($response->streamedContent()))->toBeTrue();
    $xpath = new DOMXPath($xml);

    expect($xpath->evaluate('string(/quiz/question[@type="category"]/category/text)'))->toBe('$module$/QuestionForge/Sekolah Uji/Jaringan // Dasar/Matematika')
        ->and($xpath->evaluate('count(/quiz/question[@type!="category"])'))->toBe(5.0)
        ->and($xpath->evaluate('count(/quiz/question/tags/tag[text="qf-moodle"])'))->toBe(5.0)
        ->and($xpath->evaluate('string(//question[@type="multichoice"][single="true"]/name/text)'))->toBe('QF Single — ≤ & café')
        ->and($xpath->evaluate('string(//question[@type="multichoice"][single="true"]/shuffleanswers)'))->toBe('0')
        ->and($xpath->evaluate('string(//question[@type="multichoice"][single="false"]/answer[3]/@fraction)'))->toBe('-50.00000')
        ->and($xpath->evaluate('string(//question[@type="truefalse"]/answer[text="false"]/@fraction)'))->toBe('100.00000')
        ->and($xpath->evaluate('string(//question[@type="shortanswer"]/usecase)'))->toBe('1')
        ->and($xpath->evaluate('string(//question[@type="shortanswer"]/answer[3]/text)'))->toBe('C\*')
        ->and($xpath->evaluate('string(//question[@type="shortanswer"]/answer[2]/@fraction)'))->toBe('50.00000')
        ->and($xpath->evaluate('string(//question[@type="essay"]/defaultgrade)'))->toBe('5.00000')
        ->and($xpath->evaluate('string(//question[@type="essay"]/attachments)'))->toBe('1')
        ->and($xpath->evaluate('string(//question[@type="essay"]/graderinfo/text)'))->toBe('Beri nilai berdasarkan definisi dan contoh.')
        ->and($xpath->evaluate('string(//question[@type="multichoice"][single="true"]/penalty)'))->toBe('0.25000')
        ->and($xpath->evaluate('string(//question[@type="multichoice"][single="true"]/generalfeedback/text)'))->toContain('Latihan bilangan genap &amp; ganjil.');

    $mediaName = 'qf-'.$upload->json('id').'.png';
    expect($xpath->evaluate('string(//questiontext[file]/text)'))->toContain('@@PLUGINFILE@@/'.$mediaName, ']]&gt;')
        ->and($xpath->evaluate('string(//feedback[file]/file/@name)'))->toBe($mediaName)
        ->and(base64_decode($xpath->evaluate('string(//questiontext/file)'), strict: true))->toBe(testMoodleImage())
        ->and($xpath->evaluate('string(//feedback[file]/text)'))->toContain('Benar &amp; tepat.');
});

test('exports reuse bank filters across pages and include only visible questions', function () {
    Storage::fake('local');
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $eligible = Question::factory()->for($organization)->count(18)->create([
        'name' => 'Jaringan Genap', 'created_by' => $teacher->user_id, 'status' => 'approved',
    ]);
    Question::factory()->for($organization)->create(['name' => 'Jaringan Ganjil', 'created_by' => $teacher->user_id]);
    Question::factory()->for($organization)->create(['name' => 'Jaringan Genap', 'status' => 'approved']);
    Question::factory()->create(['name' => 'Jaringan Genap', 'status' => 'approved']);
    $filters = ['q' => 'Genap', 'status' => 'approved', 'sort' => 'name_asc'];

    $this->actingAs($teacher->user)->get(route('organizations.questions.index', [$organization, ...$filters]))
        ->assertInertia(fn (Assert $page) => $page->where('questions.total', 18)->has('questions.data', 15));
    $this->post(route('organizations.exports.store', $organization), ['mode' => 'filter', 'filters' => $filters])
        ->assertRedirect();

    $job = $organization->exportJobs()->sole();
    expect($job->status)->toBe('completed')->and($job->question_count)->toBe(18)
        ->and(array_column($job->selection, 'id'))->toEqualCanonicalizing($eligible->modelKeys());
});

test('exports are private and download rechecks access to every question', function () {
    Storage::fake('local');
    $owner = OrganizationUser::factory()->create();
    $organization = $owner->organization;
    $recipient = OrganizationUser::factory()->for($organization)->create();
    $reviewer = OrganizationUser::factory()->for($organization)->create(['role' => OrganizationRole::Reviewer]);
    $otherOrg = OrganizationUser::factory()->create();
    $source = Question::factory()->for($organization)->create(['created_by' => $owner->user_id]);
    $foreign = Question::factory()->for($otherOrg->organization)->create();
    $source->sharedWith()->attach($recipient->user_id);
    $submit = route('organizations.exports.store', $organization);

    $this->actingAs($reviewer->user)->postJson($submit, ['mode' => 'selection', 'question_ids' => [$source->id]])->assertForbidden();
    $this->actingAs($recipient->user)->postJson($submit, ['mode' => 'selection', 'question_ids' => [$source->id, $foreign->id]])
        ->assertNotFound();
    $this->post($submit, ['mode' => 'selection', 'question_ids' => [$source->id]])->assertRedirect();
    $job = $organization->exportJobs()->sole();
    $download = route('organizations.exports.download', [$organization, $job]);
    $this->get($download)->assertOk();

    $this->actingAs($owner->user)->get($download)->assertNotFound();
    $this->get(route('organizations.exports.show', [$organization, $job]))->assertNotFound();

    $source->sharedWith()->detach($recipient->user_id);
    $this->actingAs($recipient->user)->get($download)->assertNotFound();
});

test('invalid Moodle fractions and missing source files produce item errors and no artifact', function () {
    Storage::fake('local');
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $category = QuestionCategory::factory()->for($organization)->create();
    $this->actingAs($teacher->user);
    $upload = $this->postJson(route('organizations.question-media.store', $organization), [
        'image' => UploadedFile::fake()->createWithContent('marker.png', testMoodleImage()),
    ])->assertCreated();

    [$single, $multiple] = moodleDrafts($category->id, $upload->json('id'));
    $multiple['answers'][0]['fraction'] = '52';
    $multiple['answers'][1]['fraction'] = '48';
    foreach ([$single, $multiple] as $draft) {
        $this->post(route('organizations.questions.store', $organization), $draft)->assertRedirect();
    }
    $asset = $organization->questionMedia()->sole();
    Storage::disk('local')->delete($asset->path);

    $this->post(route('organizations.exports.store', $organization), [
        'mode' => 'selection', 'question_ids' => $organization->questions()->pluck('id')->all(),
    ])->assertRedirect();

    $job = $organization->exportJobs()->sole();
    expect($job->status)->toBe('failed')->and($job->file_path)->toBeNull()
        ->and(array_column($job->errors, 'field'))->toContain('answers.0.fraction', 'answers.1.fraction', 'media.'.$asset->id)
        ->and(array_column($job->errors, 'name'))->toContain('QF Multiple', 'QF Single — ≤ & café');
    Storage::disk('local')->assertDirectoryEmpty('moodle-exports');
    $this->get(route('organizations.exports.download', [$organization, $job]))->assertNotFound();
});

test('a changed question fails the queued export and a replay cannot overwrite a completed file', function () {
    Storage::fake('local');
    Queue::fake([ProcessMoodleExport::class]);
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $question = Question::factory()->for($organization)->create(['created_by' => $teacher->user_id]);
    $submit = route('organizations.exports.store', $organization);
    $request = ['mode' => 'selection', 'question_ids' => [$question->id]];

    $this->actingAs($teacher->user)->post($submit, $request)->assertRedirect();
    $first = $organization->exportJobs()->sole();
    Queue::assertPushedOn('exports', ProcessMoodleExport::class, fn (ProcessMoodleExport $job): bool => $job->exportJobId === $first->id);
    $question->update(['version' => 2]);
    app()->call([new ProcessMoodleExport($first->id), 'handle']);

    expect($first->fresh()->status)->toBe('failed')->and($first->fresh()->errors[0]['question_id'])->toBe($question->id);

    $this->post($submit, $request)->assertRedirect();
    $next = $organization->exportJobs()->whereKeyNot($first->id)->sole();
    app()->call([new ProcessMoodleExport($next->id), 'handle']);
    $path = $next->fresh()->file_path;
    app()->call([new ProcessMoodleExport($next->id), 'handle']);

    expect($next->fresh()->status)->toBe('completed')->and($next->fresh()->file_path)->toBe($path)
        ->and(Storage::disk('local')->allFiles('moodle-exports'))->toBe([$path]);
});

test('the database connection queues the exact selection and expired artifacts are removed', function () {
    Storage::fake('local');
    config()->set('queue.default', 'database');
    $this->freezeTime();
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $question = Question::factory()->for($organization)->create([
        'created_by' => $teacher->user_id, 'bloom_level' => 'C3',
    ]);

    $this->actingAs($teacher->user)->post(route('organizations.exports.store', $organization), [
        'mode' => 'selection', 'question_ids' => [$question->id],
    ])->assertRedirect();

    $job = $organization->exportJobs()->sole();
    expect(DB::table('jobs')->where('queue', 'exports')->sole()->payload)->toContain($job->id)
        ->and($job->selection)->toBe([['id' => $question->id, 'version' => 1]]);
    app()->call([new ProcessMoodleExport($job->id), 'handle']);
    $ready = $job->fresh();
    expect($ready->status)->toBe('completed_with_warnings')->and($ready->warnings[0]['field'])->toBe('bloom_level');
    $this->get(route('organizations.exports.show', [$organization, $job]))
        ->assertInertia(fn (Assert $page) => $page->where('job.status', 'completed_with_warnings')->missing('job.file_path'));

    $this->travel(15)->days();
    $this->get(route('organizations.exports.download', [$organization, $job]))->assertNotFound();
    $this->artisan('questionforge:exports:prune')->assertSuccessful();

    Storage::disk('local')->assertMissing($ready->file_path);
    expect($job->fresh()->status)->toBe('expired')->and($job->fresh()->question_count)->toBe(1);
});

test('matching pairs can be updated duplicated and exported as Moodle subquestions', function () {
    Storage::fake('local');
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $pairs = [
        ['left' => 'Indonesia & ASEAN', 'right' => 'Jakarta'],
        ['left' => 'Thailand', 'right' => 'Bangkok'],
        ['left' => 'Vietnam', 'right' => 'Hà Nội'],
    ];
    $input = [
        ...essayDraft(),
        'name' => 'Pasangkan negara dengan ibu kota',
        'question_type' => 'matching',
        'difficulty' => null,
        'bloom_level' => null,
        'config' => ['shuffle_answers' => false, 'matching_pairs' => $pairs],
    ];
    $store = route('organizations.questions.store', $organization);

    $this->actingAs($teacher->user)->postJson($store, [
        ...$input, 'config' => ['shuffle_answers' => false, 'matching_pairs' => [
            ...$pairs, ['left' => 'Malaysia', 'right' => ' BANGKOK '],
        ]],
    ])->assertUnprocessable()->assertJsonValidationErrors('config.matching_pairs.3.right');

    $this->post($store, $input)->assertRedirect();
    $question = $organization->questions()->sole();
    $pairs[2]['right'] = 'Hanoi';
    $this->patch(route('organizations.questions.update', [$organization, $question]), [
        ...$input, 'version' => $question->version,
        'config' => ['shuffle_answers' => true, 'matching_pairs' => $pairs],
    ])->assertRedirect();

    $this->getJson(route('organizations.questions.revision', [$organization, $question, $question->revisions()->oldest('version')->firstOrFail()]))
        ->assertOk()->assertJsonPath('config_json.matching_pairs.2.right', 'Hà Nội');

    $this->post(route('organizations.questions.duplicate', [$organization, $question]))->assertRedirect();
    $copy = $organization->questions()->where('id', '!=', $question->id)->sole();
    expect($copy->config_json['matching_pairs'])->toBe($pairs);

    $this->post(route('organizations.exports.store', $organization), ['mode' => 'selection', 'question_ids' => [$copy->id]])
        ->assertRedirect();
    $job = $organization->exportJobs()->sole();
    expect($job->status)->toBe('completed');
    $xml = new SimpleXMLElement(Storage::disk('local')->get($job->file_path));
    $exported = $xml->xpath('/quiz/question[@type="matching"]')[0];
    expect((string) $exported->shuffleanswers)->toBe('true')
        ->and(count($exported->answer))->toBe(0)
        ->and(count($exported->subquestion))->toBe(3)
        ->and((string) $exported->subquestion[0]->text)->toBe('Indonesia & ASEAN')
        ->and((string) $exported->subquestion[2]->answer->text)->toBe('Hanoi');
});
