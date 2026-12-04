<?php

use App\Models\AiJob;
use App\Models\OrganizationUser;
use App\Models\Question;
use App\Models\QuestionCategory;
use App\Models\QuestionMedia;
use App\Models\QuestionTag;
use App\Models\Subject;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('bank filters text taxonomy status and dates inside the visible organization scope', function () {
    $owner = OrganizationUser::factory()->create();
    $organization = $owner->organization;
    $subject = Subject::factory()->for($organization)->create();
    $category = QuestionCategory::factory()->for($organization)->create();
    $tag = QuestionTag::factory()->for($organization)->create();
    $attributes = [
        'created_by' => $owner->user_id, 'subject_id' => $subject->id, 'category_id' => $category->id,
        'name' => 'Aritmetika', 'question_text' => '<p>Bilangan binomial</p>', 'status' => 'approved',
        'difficulty' => 'easy', 'bloom_level' => 'C2', 'created_at' => '2026-11-20 10:00:00',
    ];
    $visible = Question::factory()->for($organization)->create($attributes);
    Question::factory()->for($organization)->create([...$attributes, 'status' => 'draft']);
    Question::factory()->for($organization)->create([...$attributes, 'created_by' => OrganizationUser::factory()->for($organization)->create()->user_id]);
    Question::factory()->create(['name' => 'Bilangan binomial', 'status' => 'approved']);
    $visible->tags()->attach($tag->id, ['organization_id' => $organization->id]);

    $this->actingAs($owner->user)->get(route('organizations.questions.index', [
        'organization' => $organization,
        'q' => 'binomial',
        'status' => 'approved',
        'subject_id' => $subject->id,
        'category_id' => $category->id,
        'tag_id' => $tag->id,
        'created_by' => $owner->user_id,
        'question_type' => 'essay',
        'difficulty' => 'easy',
        'bloom_level' => 'C2',
        'from' => '2026-11-20',
        'to' => '2026-11-20',
        'sort' => 'name_asc',
    ]))->assertInertia(fn (Assert $page) => $page
        ->component('organizations/questions/index')
        ->has('questions.data', 1)
        ->where('questions.data.0.id', $visible->id)
        ->where('questions.data.0.tags.0.name', $tag->name));
});

test('bulk classification and archive are atomic and restricted to authorized questions', function () {
    $owner = OrganizationUser::factory()->create();
    $organization = $owner->organization;
    [$first, $second] = Question::factory()->for($organization)->count(2)->create(['created_by' => $owner->user_id])->all();
    $other = Question::factory()->for($organization)->create();
    $outside = Question::factory()->create();
    $category = QuestionCategory::factory()->for($organization)->create();
    $tag = QuestionTag::factory()->for($organization)->create();
    $foreignTag = QuestionTag::factory()->create();
    $this->actingAs($owner->user);
    $url = route('organizations.questions.bulk', $organization);

    $this->postJson($url, ['question_ids' => [$first->id, $other->id], 'action' => 'archive'])->assertNotFound();
    $this->postJson($url, ['question_ids' => [$first->id, $outside->id], 'action' => 'archive'])->assertNotFound();
    $this->postJson($url, ['question_ids' => [$first->id], 'action' => 'tag', 'tag_ids' => [$foreignTag->id]])
        ->assertUnprocessable()->assertJsonValidationErrors('tag_ids');
    $this->assertDatabaseCount('question_revisions', 0);

    $ids = [$first->id, $second->id];
    $this->post($url, ['question_ids' => $ids, 'action' => 'category', 'category_id' => $category->id])->assertRedirect();
    $this->post($url, ['question_ids' => $ids, 'action' => 'tag', 'tag_ids' => [$tag->id]])->assertRedirect();
    $this->post($url, ['question_ids' => $ids, 'action' => 'archive'])->assertRedirect();

    foreach ([$first, $second] as $question) {
        expect($question->refresh()->category_id)->toBe($category->id)
            ->and($question->tags()->sole()->id)->toBe($tag->id)
            ->and($question->status)->toBe('archived');
        $this->assertDatabaseHas('question_revisions', [
            'question_id' => $question->id, 'version' => 4, 'previous_status' => 'draft', 'status' => 'archived',
        ]);
    }

    $this->post($url, ['question_ids' => $ids, 'action' => 'restore'])->assertRedirect();
    expect($first->refresh()->status)->toBe('draft')->and($second->refresh()->status)->toBe('draft');
});

test('administrators manage tags and cannot delete one still assigned', function () {
    $admin = OrganizationUser::factory()->administrator()->create();
    $organization = $admin->organization;
    $teacher = OrganizationUser::factory()->for($organization)->create();
    $outside = QuestionTag::factory()->create();
    $question = Question::factory()->for($organization)->create();
    $this->actingAs($admin->user);

    $this->post(route('organizations.tags.store', $organization), ['name' => 'Latihan Ujian'])->assertRedirect();
    $tag = $organization->tags()->sole();
    $this->postJson(route('organizations.tags.store', $organization), ['name' => 'latihan ujian'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->patch(route('organizations.tags.update', [$organization, $tag]), ['name' => 'Latihan Dasar'])->assertRedirect();

    $question->tags()->attach($tag->id, ['organization_id' => $organization->id]);

    $this->deleteJson(route('organizations.tags.destroy', [$organization, $tag]))->assertUnprocessable()->assertJsonValidationErrors('tag');
    $this->deleteJson(route('organizations.tags.destroy', [$organization, $outside]))->assertNotFound();

    $this->patch(route('organizations.questions.action', [$organization, $question]), ['action' => 'replace_tags', 'tag_ids' => []])->assertRedirect();
    $this->delete(route('organizations.tags.destroy', [$organization, $tag]))->assertRedirect();

    $this->assertModelMissing($tag);
    $this->actingAs($teacher->user)->postJson(route('organizations.tags.store', $organization), ['name' => 'Tidak boleh'])->assertForbidden();
});

test('selected teachers can read and duplicate shared questions with independent media access', function () {
    Storage::fake('local');
    $owner = OrganizationUser::factory()->create();
    $organization = $owner->organization;
    $recipient = OrganizationUser::factory()->for($organization)->create();
    $outsider = OrganizationUser::factory()->create();
    $this->actingAs($owner->user);

    $uploaded = $this->post(route('organizations.question-media.store', $organization), [
        'image' => UploadedFile::fake()->image('diagram.png', 60, 60),
    ], ['Accept' => 'application/json'])->assertCreated();
    $sourceId = $uploaded->json('id');
    $draft = essayDraft();
    $draft['content_json']['content'][] = ['type' => 'image', 'attrs' => ['mediaId' => $sourceId]];
    $this->post(route('organizations.questions.store', $organization), $draft)->assertRedirect();
    $question = $organization->questions()->sole();
    $tag = QuestionTag::factory()->for($organization)->create();
    $question->tags()->attach($tag->id, ['organization_id' => $organization->id]);
    $action = route('organizations.questions.action', [$organization, $question]);
    $detail = route('organizations.questions.show', [$organization, $question]);

    $this->patchJson($action, ['action' => 'share', 'user_ids' => [$outsider->user_id]])
        ->assertUnprocessable()->assertJsonValidationErrors('user_ids');
    $this->patch($action, ['action' => 'share', 'user_ids' => [$recipient->user_id]])->assertRedirect();

    $this->actingAs($recipient->user)->get($detail)->assertInertia(fn (Assert $page) => $page
        ->where('question.id', $question->id)->where('canManage', false)->where('history', null));
    $this->get($uploaded->json('url'))->assertOk();
    $this->get(route('organizations.questions.revision', [$organization, $question, $question->revisions()->sole()]))->assertForbidden();
    $this->patchJson($action, ['action' => 'archive'])->assertForbidden();

    $copied = $this->post(route('organizations.questions.duplicate', [$organization, $question]));
    $copy = $organization->questions()->where('created_by', $recipient->user_id)->sole();
    $copied->assertRedirect(route('organizations.questions.edit', [$organization, $copy]));
    $media = $copy->media()->sole();
    $original = QuestionMedia::query()->findOrFail($sourceId);

    expect($media->id)->not->toBe($sourceId)
        ->and($media->path)->toBe($original->path)
        ->and($copy->question_text)->toContain($media->id)
        ->and($copy->question_text)->not->toContain($sourceId)
        ->and($copy->tags()->sole()->id)->toBe($tag->id)
        ->and($copy->status)->toBe('draft');

    $this->actingAs($owner->user)->patch($action, ['action' => 'share', 'user_ids' => []])->assertRedirect();
    $this->actingAs($recipient->user)->get($detail)->assertNotFound();
    $this->get($uploaded->json('url'))->assertNotFound();
    $this->get(route('organizations.question-media.show', [$organization, $media]))->assertOk();
});

test('restoring revisions appends a new draft and retains the current and prior snapshots', function () {
    $owner = OrganizationUser::factory()->create();
    $organization = $owner->organization;
    $this->actingAs($owner->user)->post(route('organizations.questions.store', $organization), essayDraft())->assertRedirect();
    $question = $organization->questions()->sole();
    $original = $question->revisions()->sole();

    $this->patch(route('organizations.questions.update', [$organization, $question]), [
        ...essayDraft(), 'version' => 1, 'name' => 'Revisi baru',
    ])->assertRedirect();

    $this->getJson(route('organizations.questions.revision', [$organization, $question, $original]))
        ->assertOk()->assertJsonPath('name', essayDraft()['name']);

    $other = Question::factory()->for($organization)->create(['created_by' => $owner->user_id]);

    $this->post(route('organizations.questions.restore', [$organization, $other, $original]))->assertNotFound();
    $this->post(route('organizations.questions.restore', [$organization, $question, $original]))
        ->assertRedirect(route('organizations.questions.show', [$organization, $question]));

    expect($question->refresh()->name)->toBe(essayDraft()['name'])
        ->and($question->version)->toBe(3)
        ->and($question->status)->toBe('draft');
    $this->assertDatabaseHas('question_revisions', ['question_id' => $question->id, 'version' => 2, 'change_summary' => 'Isi soal diperbarui']);
    expect($question->revisions()->where('version', 2)->sole()->snapshot['question']['name'])->toBe('Revisi baru');
});

test('an AI handoff lists only accessible saved questions for the owner of that request', function () {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $other = OrganizationUser::factory()->for($organization)->create();
    $saved = Question::factory()->count(16)->for($organization)->for($teacher->user, 'author')->create();
    Question::factory()->for($organization)->for($teacher->user, 'author')->create();
    $inaccessible = Question::factory()->for($organization)->for($other->user, 'author')->create();
    $foreign = Question::factory()->for($teacher->user, 'author')->create();
    $job = AiJob::factory()->for($organization)->create([
        'user_id' => $teacher->user_id,
        'status' => 'completed',
        'accepted' => [...$saved->modelKeys(), $inaccessible->id, $foreign->id],
    ]);
    $url = route('organizations.questions.index', [$organization, 'ai_job' => $job->id]);

    $this->actingAs($teacher->user)->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('aiJob', $job->id)
        ->where('questions.total', 16)
        ->where('questions.last_page', 1)
        ->where('questions.data', fn ($data) => collect($data)->pluck('id')->sort()->values()->all() === $saved->pluck('id')->sort()->values()->all()));

    $this->actingAs($other->user)->get($url)->assertNotFound();
});
