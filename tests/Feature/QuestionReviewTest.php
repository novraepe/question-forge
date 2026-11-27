<?php

use App\Models\OrganizationRole;
use App\Models\OrganizationUser;
use App\Models\Question;
use Inertia\Testing\AssertableInertia as Assert;

test('assigned reviewer can comment request changes and approve a resubmitted draft', function () {
    $owner = OrganizationUser::factory()->create();
    $organization = $owner->organization;
    $admin = OrganizationUser::factory()->for($organization)->administrator()->create();
    $reviewer = OrganizationUser::factory()->for($organization)->create(['role' => OrganizationRole::Reviewer]);
    $unassigned = OrganizationUser::factory()->for($organization)->create(['role' => OrganizationRole::Reviewer]);
    $outside = OrganizationUser::factory()->create(['role' => OrganizationRole::Reviewer]);
    $question = Question::factory()->for($organization)->create(['created_by' => $owner->user_id]);

    $ids = [$organization, $question];
    $bank = route('organizations.questions.action', $ids);
    $review = route('organizations.questions.review', $ids);
    $detail = route('organizations.questions.show', $ids);
    $queue = route('organizations.reviews.index', $organization);

    $this->actingAs($owner->user)->patch($bank, ['action' => 'submit'])->assertRedirect();
    $this->patchJson(route('organizations.questions.update', $ids), [...essayDraft(), 'version' => 2])->assertForbidden();

    $this->actingAs($admin->user)->get($queue)->assertInertia(fn (Assert $page) => $page
        ->has('questions.data', 1)->where('questions.data.0.status', 'submitted'));
    $this->postJson($review, ['action' => 'assign', 'reviewer_id' => $outside->user_id])
        ->assertUnprocessable()->assertJsonValidationErrors('reviewer_id');
    $this->post($review, ['action' => 'assign', 'reviewer_id' => $reviewer->user_id])->assertRedirect($detail);

    $this->actingAs($unassigned->user)->get($detail)->assertNotFound();
    $this->postJson($review, ['action' => 'approve'])->assertNotFound();
    $this->actingAs($reviewer->user)->get($queue)->assertInertia(fn (Assert $page) => $page
        ->has('questions.data', 1)->where('questions.data.0.id', $question->id));
    $this->post($review, ['action' => 'comment', 'comment' => 'Tinjau contoh perhitungannya.'])->assertRedirect($detail);
    $this->postJson($review, ['action' => 'request_revision'])->assertUnprocessable()->assertJsonValidationErrors('comment');
    $this->post($review, ['action' => 'request_revision', 'comment' => 'Tambahkan bukti.'])->assertRedirect($queue);
    expect($question->refresh()->status)->toBe('revision_requested');
    $this->assertDatabaseHas('review_comments', ['body' => 'Tinjau contoh perhitungannya.']);

    $this->actingAs($owner->user)->get($detail)->assertInertia(fn (Assert $page) => $page
        ->where('history.data.0.comment', 'Tambahkan bukti.')
        ->where('history.data.0.previous_status', 'in_review')
        ->where('history.data.0.status', 'revision_requested'));
    $this->patch(route('organizations.questions.update', $ids), [...essayDraft(), 'version' => $question->version])->assertRedirect();
    expect($question->refresh()->status)->toBe('draft');
    $this->patch($bank, ['action' => 'submit'])->assertRedirect();

    $this->actingAs($admin->user)->post($review, ['action' => 'assign', 'reviewer_id' => $reviewer->user_id])->assertRedirect();
    $this->actingAs($reviewer->user)->post($review, ['action' => 'approve', 'comment' => 'Sudah sesuai.'])->assertRedirect($queue);
    $this->assertDatabaseHas('question_revisions', [
        'question_id' => $question->id, 'changed_by' => $reviewer->user_id,
        'previous_status' => 'in_review', 'status' => 'approved', 'comment' => 'Sudah sesuai.',
    ]);
    expect($question->fresh()->status)->toBe('approved');

    $this->actingAs($owner->user)->patch(route('organizations.questions.update', $ids), [...essayDraft(), 'version' => $question->fresh()->version])
        ->assertRedirect();
    expect($question->fresh()->status)->toBe('draft');
});

test('reassigning a review revokes the previous reviewers access and preserves their task', function () {
    $admin = OrganizationUser::factory()->administrator()->create();
    $organization = $admin->organization;
    $first = OrganizationUser::factory()->for($organization)->create(['role' => OrganizationRole::Reviewer]);
    $second = OrganizationUser::factory()->for($organization)->create(['role' => OrganizationRole::Reviewer]);
    $question = Question::factory()->for($organization)->create(['status' => 'submitted']);
    $url = route('organizations.questions.review', [$organization, $question]);

    $this->actingAs($admin->user)->post($url, ['action' => 'assign', 'reviewer_id' => $first->user_id])->assertRedirect();
    $this->post($url, ['action' => 'assign', 'reviewer_id' => $second->user_id])->assertRedirect();

    $this->assertDatabaseHas('review_tasks', ['question_id' => $question->id, 'assigned_to' => $first->user_id, 'status' => 'reassigned']);
    expect($question->activeReviews()->sole()->assigned_to)->toBe($second->user_id);

    $this->actingAs($first->user)->postJson($url, ['action' => 'approve'])->assertNotFound();
    $this->actingAs($second->user)->post($url, ['action' => 'approve'])->assertRedirect();
    expect($question->fresh()->status)->toBe('approved');
});

test('direct approval requires an explicit organization setting and does not affect other organizations', function () {
    $owner = OrganizationUser::factory()->create();
    $organization = $owner->organization;
    $admin = OrganizationUser::factory()->for($organization)->administrator()->create();
    $question = Question::factory()->for($organization)->create(['created_by' => $owner->user_id]);
    $other = OrganizationUser::factory()->create();
    $otherQuestion = Question::factory()->for($other->organization)->create(['created_by' => $other->user_id]);
    $url = route('organizations.questions.action', [$organization, $question]);

    $this->actingAs($owner->user)->patchJson($url, ['action' => 'approve_direct'])->assertUnprocessable();
    $this->patchJson(route('organizations.update', $organization), ['name' => $organization->name, 'review_required' => false])->assertForbidden();

    $this->actingAs($admin->user)->patch(route('organizations.update', $organization), [
        'name' => $organization->name, 'review_required' => false,
    ])->assertRedirect();
    $this->actingAs($owner->user)->patch($url, ['action' => 'approve_direct'])->assertRedirect();
    expect($question->fresh()->status)->toBe('approved');

    $this->actingAs($other->user)->patchJson(route('organizations.questions.action', [$other->organization, $otherQuestion]), [
        'action' => 'approve_direct',
    ])->assertUnprocessable();
    expect($otherQuestion->fresh()->status)->toBe('draft');
});
