<?php

use App\Models\AcademicYear;
use App\Models\OrganizationUser;
use App\Models\QuestionCategory;
use App\Models\Subject;
use Inertia\Testing\AssertableInertia as Assert;

test('administrators can create, edit and delete academic years', function () {
    $administrator = OrganizationUser::factory()->administrator()->create();
    $organization = $administrator->organization;
    $index = route('organizations.academic-years.index', $organization);
    $this->actingAs($administrator->user);

    $this->post(route('organizations.academic-years.store', $organization), [
        'name' => '2026/2027',
        'starts_on' => '2026-07-01',
        'ends_on' => '2027-06-30',
        'is_active' => true,
    ])->assertRedirect($index);

    $year = $organization->academicYears()->sole();

    $this->get($index)->assertInertia(fn (Assert $page) => $page
        ->component('organizations/academic')
        ->where('records.data.0.starts_on', '2026-07-01'));

    $this->patch(route('organizations.academic-years.update', [$organization, $year]), [
        'name' => '2026/2027',
        'starts_on' => '2026-08-01',
        'ends_on' => null,
        'is_active' => false,
    ])->assertRedirect($index);

    expect($year->refresh()->starts_on->toDateString())->toBe('2026-08-01')
        ->and($year->ends_on)->toBeNull()
        ->and($year->is_active)->toBeFalse();

    $this->delete(route('organizations.academic-years.destroy', [$organization, $year]))->assertRedirect($index);
    $this->assertModelMissing($year);
});

test('an academic year cannot end before it starts', function () {
    $administrator = OrganizationUser::factory()->administrator()->create();

    $this->actingAs($administrator->user)
        ->postJson(route('organizations.academic-years.store', $administrator->organization), [
            'name' => '2026/2027',
            'starts_on' => '2026-07-01',
            'ends_on' => '2026-06-30',
            'is_active' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('ends_on');
    $this->assertDatabaseCount('academic_years', 0);
});

test('administrators can create, update, filter and delete subjects without including another organization', function () {
    $administrator = OrganizationUser::factory()->administrator()->create();
    $organization = $administrator->organization;
    $other = Subject::factory()->create(['name' => 'Matematika Dasar', 'is_active' => false]);
    Subject::factory()->for($organization)->create(['name' => 'Matematika Lanjut', 'is_active' => true]);
    Subject::factory()->for($organization)->create(['name' => 'Fisika', 'is_active' => false]);
    $index = route('organizations.subjects.index', $organization);
    $this->actingAs($administrator->user);

    $this->post(route('organizations.subjects.store', $organization), [
        'organization_id' => $other->organization_id,
        'name' => 'Matematika Dasar',
        'code' => 'MAT',
        'description' => 'Pengantar konsep.',
        'is_active' => true,
    ])->assertRedirect($index);

    $subject = $organization->subjects()->where('code', 'MAT')->sole();

    $this->patch(route('organizations.subjects.update', [$organization, $subject]), [
        'name' => 'Matematika Dasar',
        'code' => 'MTK',
        'is_active' => false,
    ])->assertRedirect($index);
    expect($subject->refresh()->code)->toBe('MTK');

    $this->get(route('organizations.subjects.index', [
        'organization' => $organization,
        'search' => 'Matematika',
        'status' => 'inactive',
    ]))->assertInertia(fn (Assert $page) => $page
        ->component('organizations/academic')
        ->has('records.data', 1)
        ->where('records.data.0.id', $subject->id));

    $this->delete(route('organizations.subjects.destroy', [$organization, $subject]))->assertRedirect($index);
    $this->assertModelMissing($subject);
    $this->assertModelExists($other);
});

test('members can read academic structure but do not have write permissions', function () {
    $member = OrganizationUser::factory()->create();
    $organization = $member->organization;
    $subject = Subject::factory()->for($organization)->create();

    $this->actingAs($member->user)
        ->get(route('organizations.subjects.index', $organization))
        ->assertInertia(fn (Assert $page) => $page
            ->where('organizationContext.canManage', false)
            ->where('records.data.0.id', $subject->id));

    $this->post(route('organizations.subjects.store', $organization), [
        'name' => 'Tidak diizinkan',
        'is_active' => true,
    ])->assertForbidden();
    $this->assertDatabaseCount('subjects', 1);
});

test('academic records cannot be addressed through the wrong organization', function () {
    $administrator = OrganizationUser::factory()->administrator()->create();
    $organization = $administrator->organization;
    $subject = Subject::factory()->create();
    $year = AcademicYear::factory()->for($subject->organization)->create();
    $category = QuestionCategory::factory()->for($subject->organization)->create();
    $this->actingAs($administrator->user);

    $this->get(route('organizations.subjects.index', $subject->organization))->assertNotFound();
    $this->patch(route('organizations.subjects.update', [$organization, $subject]), [
        'name' => 'Tidak diizinkan',
        'is_active' => false,
    ])->assertNotFound();
    $this->delete(route('organizations.academic-years.destroy', [$organization, $year]))->assertNotFound();
    $this->delete(route('organizations.categories.destroy', [$organization, $category]))->assertNotFound();

    expect($subject->refresh()->is_active)->toBeTrue();
    $this->assertModelExists($year);
    $this->assertModelExists($category);
});

test('categories can be created under a parent, moved to the root and deleted', function () {
    $administrator = OrganizationUser::factory()->administrator()->create();
    $organization = $administrator->organization;
    $parent = QuestionCategory::factory()->for($organization)->create();
    $index = route('organizations.categories.index', $organization);
    $this->actingAs($administrator->user);

    $this->post(route('organizations.categories.store', $organization), [
        'name' => 'Subkategori',
        'parent_id' => $parent->id,
        'sort_order' => 3,
        'is_active' => true,
    ])->assertRedirect($index);

    $child = $parent->children()->sole();
    expect($child->created_by)->toBe($administrator->user_id)
        ->and($child->sort_order)->toBe(3);

    $this->deleteJson(route('organizations.categories.destroy', [$organization, $parent]))
        ->assertUnprocessable()->assertJsonValidationErrors('category');

    $this->patch(route('organizations.categories.update', [$organization, $child]), [
        'name' => 'Dipindahkan',
        'parent_id' => null,
        'sort_order' => 0,
        'is_active' => false,
    ])->assertRedirect($index);
    expect($child->refresh()->parent_id)->toBeNull()
        ->and($child->name)->toBe('Dipindahkan')
        ->and($child->is_active)->toBeFalse();

    $this->delete(route('organizations.categories.destroy', [$organization, $parent]))->assertRedirect($index);
    $this->assertModelMissing($parent);
    $this->assertModelExists($child);
});

test('category changes reject foreign parents and ancestry cycles', function () {
    $administrator = OrganizationUser::factory()->administrator()->create();
    $organization = $administrator->organization;
    $parent = QuestionCategory::factory()->for($organization)->create();
    $child = QuestionCategory::factory()->for($organization)->for($parent, 'parent')->create();
    $grandchild = QuestionCategory::factory()->for($organization)->for($child, 'parent')->create();
    $other = QuestionCategory::factory()->create();
    $this->actingAs($administrator->user);

    foreach ([$parent, $grandchild, $other] as $invalidParent) {
        $this->patchJson(route('organizations.categories.update', [$organization, $parent]), [
            'name' => $parent->name,
            'parent_id' => $invalidParent->id,
            'sort_order' => 0,
            'is_active' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('parent_id');
    }

    expect($parent->refresh()->parent_id)->toBeNull();
});
