<?php

use App\Models\OrganizationRole;
use App\Models\OrganizationUser;
use App\Models\Question;
use App\Models\QuestionCategory;
use App\Models\QuestionType;
use App\Models\Subject;
use Inertia\Testing\AssertableInertia as Assert;

dataset('editor types', [
    'single choice' => [
        QuestionType::MultipleChoiceSingle->value,
        ['shuffle_answers' => true],
        [
            ['answer_json' => editorDocument('Dua'), 'fraction' => '100'],
            ['answer_json' => editorDocument('Tiga'), 'fraction' => '0'],
        ],
        ['100.00000', '0.00000'],
    ],
    'multiple choice' => [
        QuestionType::MultipleChoiceMultiple->value,
        ['shuffle_answers' => false],
        [
            ['answer_json' => editorDocument('Dua'), 'fraction' => '33.33333'],
            ['answer_json' => editorDocument('Empat'), 'fraction' => '33.33333'],
            ['answer_json' => editorDocument('Enam'), 'fraction' => '33.33333'],
            ['answer_json' => editorDocument('Tiga'), 'fraction' => '-50'],
        ],
        ['33.33333', '33.33333', '33.33333', '-50.00000'],
    ],
    'true false' => [
        QuestionType::TrueFalse->value,
        ['correct_answer' => false],
        [
            ['feedback_json' => editorDocument('Coba lagi.')],
            ['feedback_json' => editorDocument('Tepat.')],
        ],
        ['0.00000', '100.00000'],
    ],
    'short answer' => [
        QuestionType::ShortAnswer->value,
        ['case_sensitive' => true],
        [
            ['answer_text' => 'DUA', 'fraction' => '75'],
            ['answer_text' => 'dua', 'fraction' => '100', 'feedback_json' => editorDocument('Tepat.')],
        ],
        ['75.00000', '100.00000'],
    ],
    'essay' => [QuestionType::Essay->value, essayDraft()['config'], [], []],
]);

test('authors can preview create and edit each MVP type', function (string $type, array $config, array $answers, array $fractions) {
    $author = OrganizationUser::factory()->create();
    $organization = $author->organization;
    $subject = Subject::factory()->for($organization)->create();
    $category = QuestionCategory::factory()->for($organization)->create();
    $draft = [
        ...essayDraft(),
        'question_type' => $type,
        'config' => $config,
        'answers' => $answers,
        'subject_id' => $subject->id,
        'category_id' => $category->id,
        'status' => 'approved',
    ];
    $this->actingAs($author->user);

    $this->get(route('organizations.questions.create', $organization))->assertInertia(fn (Assert $page) => $page
        ->component('organizations/questions/editor')
        ->where('question', null)
        ->where('subjects.0.id', $subject->id)
        ->where('categories.0.id', $category->id));

    $preview = $this->postJson(route('organizations.questions.preview', $organization), $draft)
        ->assertOk()
        ->assertJsonPath('question_type', $type)
        ->assertJsonPath('question_text', '<p>Jelaskan jawaban Anda.</p>')
        ->assertJsonCount(count($answers), 'answers');
    $this->assertDatabaseCount('questions', 0);

    $response = $this->post(route('organizations.questions.store', $organization), $draft);
    $question = $organization->questions()->sole();

    $response->assertRedirect(route('organizations.questions.edit', [$organization, $question]));
    expect($question->question_type->value)->toBe($type)
        ->and($question->question_text)->toBe($preview->json('question_text'))
        ->and($question->general_feedback)->toBe($preview->json('general_feedback'))
        ->and($question->config_json)->toEqual($config)
        ->and($question->status)->toBe('draft')
        ->and($question->created_by)->toBe($author->user_id)
        ->and($question->answers->map(fn ($answer) => $answer->fraction)->all())->toBe($fractions);

    $this->get(route('organizations.questions.edit', [$organization, $question]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('organizations/questions/editor')
            ->where('question.id', $question->id)
            ->where('question.config', $config)
            ->has('question.answers', count($answers)));

    $revision = [...$draft, 'version' => 1, 'name' => 'Draf yang diperbarui'];
    $this->postJson(route('organizations.questions.preview-edit', [$organization, $question]), $revision)
        ->assertOk()->assertJsonPath('name', 'Draf yang diperbarui');

    $this->patch(route('organizations.questions.update', [$organization, $question]), $revision)
        ->assertRedirect(route('organizations.questions.edit', [$organization, $question]));
    expect($question->refresh()->name)->toBe('Draf yang diperbarui')
        ->and($question->version)->toBe(2)
        ->and($question->answers()->count())->toBe(count($answers));
})->with('editor types');

test('a stale version cannot replace the current draft', function () {
    $author = OrganizationUser::factory()->create();
    $question = Question::factory()->for($author->organization)->create(['created_by' => $author->user_id, 'version' => 2]);

    $this->actingAs($author->user)
        ->patchJson(route('organizations.questions.update', [$author->organization, $question]), [...essayDraft(), 'version' => 1])
        ->assertUnprocessable()->assertJsonValidationErrors('version');

    expect($question->fresh()->version)->toBe(2)
        ->and($question->fresh()->name)->toBe($question->name);
});

test('teachers only find their own drafts and reviewers cannot author', function () {
    $owner = OrganizationUser::factory()->create();
    $organization = $owner->organization;
    $otherTeacher = OrganizationUser::factory()->for($organization)->create();
    $reviewer = OrganizationUser::factory()->for($organization)->create(['role' => OrganizationRole::Reviewer]);
    $admin = OrganizationUser::factory()->for($organization)->administrator()->create();
    $ownDraft = Question::factory()->for($organization)->create(['created_by' => $owner->user_id]);
    $otherDraft = Question::factory()->for($organization)->create(['created_by' => $otherTeacher->user_id]);
    $crossTenant = Question::factory()->create();
    $route = route('organizations.questions.index', $organization);

    $this->get($route)->assertRedirect(route('login'));
    $this->actingAs($owner->user)->get($route)->assertInertia(fn (Assert $page) => $page
        ->has('questions.data', 1)->where('questions.data.0.id', $ownDraft->id));
    $this->get(route('organizations.questions.edit', [$organization, $otherDraft]))->assertNotFound();
    $this->patchJson(route('organizations.questions.update', [$organization, $otherDraft]), [...essayDraft(), 'version' => 1])->assertNotFound();
    $this->get(route('organizations.questions.edit', [$organization, $crossTenant]))->assertNotFound();

    $this->actingAs($reviewer->user)->postJson(route('organizations.questions.store', $organization), essayDraft())->assertForbidden();
    $this->actingAs($admin->user)->get($route)->assertInertia(fn (Assert $page) => $page->has('questions.data', 2));
});

test('category and subject assignments stay in the organization and prevent deletion while used', function () {
    $admin = OrganizationUser::factory()->administrator()->create();
    $organization = $admin->organization;
    $subject = Subject::factory()->for($organization)->create();
    $category = QuestionCategory::factory()->for($organization)->create();
    $foreignSubject = Subject::factory()->create();
    $foreignCategory = QuestionCategory::factory()->create();
    $this->actingAs($admin->user);

    $this->postJson(route('organizations.questions.store', $organization), [
        ...essayDraft(), 'subject_id' => $foreignSubject->id, 'category_id' => $foreignCategory->id,
    ])->assertUnprocessable()->assertJsonValidationErrors(['subject_id', 'category_id']);
    $this->assertDatabaseCount('questions', 0);

    Question::factory()->for($organization)->create(['subject_id' => $subject->id, 'category_id' => $category->id]);

    $this->deleteJson(route('organizations.subjects.destroy', [$organization, $subject]))->assertUnprocessable()->assertJsonValidationErrors('subject');
    $this->deleteJson(route('organizations.categories.destroy', [$organization, $category]))->assertUnprocessable()->assertJsonValidationErrors('category');
});

test('preview and save reject invalid grading rules for each objective type', function (string $type, array $config, array $answers) {
    $author = OrganizationUser::factory()->create();
    $this->actingAs($author->user);
    $draft = [...essayDraft(), 'question_type' => $type, 'config' => $config, 'answers' => $answers];

    $this->postJson(route('organizations.questions.preview', $author->organization), $draft)->assertUnprocessable()->assertJsonValidationErrors('answers');
    $this->postJson(route('organizations.questions.store', $author->organization), $draft)->assertUnprocessable()->assertJsonValidationErrors('answers');
    $this->assertDatabaseCount('questions', 0);
})->with([
    'single choice with two keys' => [
        'multiple_choice_single', ['shuffle_answers' => true],
        [
            ['answer_json' => editorDocument('Dua'), 'fraction' => '100'],
            ['answer_json' => editorDocument('Empat'), 'fraction' => '100'],
        ],
    ],
    'multiple choice below 100 percent' => [
        'multiple_choice_multiple', ['shuffle_answers' => true],
        [
            ['answer_json' => editorDocument('Dua'), 'fraction' => '60'],
            ['answer_json' => editorDocument('Empat'), 'fraction' => '30'],
        ],
    ],
    'true false lacks fixed second answer' => ['true_false', ['correct_answer' => false], [[]]],
    'short answer lacks full credit' => ['short_answer', ['case_sensitive' => false], [['answer_text' => 'Dua', 'fraction' => '50']]],
]);

test('HTML is generated from allowlisted JSON with meaningful whitespace preserved', function () {
    $author = OrganizationUser::factory()->create();
    $markup = [
        'type' => 'doc',
        'content' => [
            [
                'type' => 'paragraph',
                'attrs' => ['onclick' => 'unexpected'],
                'content' => [
                    ['type' => 'text', 'text' => 'Kata '],
                    ['type' => 'text', 'text' => '<contoh>', 'marks' => [['type' => 'bold']]],
                    ['type' => 'text', 'text' => ' lanjut'],
                ],
            ],
            ['type' => 'codeBlock', 'content' => [['type' => 'text', 'text' => "  2 < 3\n"]]],
        ],
    ];

    $this->actingAs($author->user)
        ->postJson(route('organizations.questions.preview', $author->organization), [
            ...essayDraft(), 'content_json' => $markup, 'question_text' => '<script>unexpected</script>',
        ])
        ->assertOk()
        ->assertJsonPath('question_text', "<p>Kata <strong>&lt;contoh&gt;</strong> lanjut</p><pre><code>  2 &lt; 3\n</code></pre>")
        ->assertJsonMissingPath('content_json.content.0.attrs.onclick');

    $markup['content'][0]['content'][1]['marks'] = [['type' => 'link', 'attrs' => ['href' => 'javascript:unexpected()']]];

    $this->postJson(route('organizations.questions.preview', $author->organization), [...essayDraft(), 'content_json' => $markup])
        ->assertUnprocessable()->assertJsonValidationErrors('content_json');
});

test('malformed question type input receives a validation error', function () {
    $author = OrganizationUser::factory()->create();

    $this->actingAs($author->user)
        ->postJson(route('organizations.questions.store', $author->organization), [
            ...essayDraft(), 'question_type' => ['essay'],
        ])->assertUnprocessable()->assertJsonValidationErrors('question_type');
});
