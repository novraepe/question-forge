<?php

use App\Models\Organization;
use App\Models\OrganizationRole;
use App\Models\OrganizationUser;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

test('an operator can provision an account and the first organization administrator', function () {
    $this->artisan('questionforge:user:create', ['name' => 'School Admin', 'email' => 'Admin@Example.com'])
        ->expectsQuestion('Kata sandi baru', 'initial-test-password')
        ->expectsQuestion('Ulangi kata sandi baru', 'initial-test-password')
        ->assertSuccessful();
    $admin = User::query()->where('email', 'admin@example.com')->sole();

    $this->artisan('questionforge:organization:create', [
        'name' => 'Sekolah Pertama',
        'admin-email' => 'Admin@Example.com',
    ])->assertSuccessful();

    $organization = Organization::query()->where('slug', 'sekolah-pertama')->sole();

    expect($organization->roleOf($admin))->toBe(OrganizationRole::Administrator);
    $this->assertDatabaseCount('organization_users', 1);

    $this->post(route('login.store'), [
        'email' => $admin->email,
        'password' => 'initial-test-password',
    ])->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($admin);
});

test('an organization cannot be provisioned with an unknown administrator or duplicate slug', function () {
    $existing = Organization::factory()->create(['slug' => 'sekolah-pertama']);
    $user = User::factory()->create();

    $this->artisan('questionforge:organization:create', [
        'name' => 'Sekolah Baru',
        'admin-email' => 'unknown@example.com',
    ])->assertFailed();

    $this->artisan('questionforge:organization:create', [
        'name' => 'Sekolah Pertama',
        'admin-email' => $user->email,
    ])->assertFailed();

    $this->assertDatabaseCount('organizations', 1);
    expect($existing->memberships()->exists())->toBeFalse();
});

test('dashboard lists only the users active organizations and verifies the selected context', function () {
    $membership = OrganizationUser::factory()->create();
    $other = OrganizationUser::factory()->create();
    $suspended = Organization::factory()->create(['status' => 'suspended']);
    OrganizationUser::factory()->for($suspended)->for($membership->user)->create();

    $this->get(route('organizations.show', $membership->organization))->assertRedirect(route('login'));

    $this->actingAs($membership->user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('organizations.data', 1)
            ->where('organizations.data.0.id', $membership->organization_id));

    $this->get(route('organizations.show', $membership->organization))
        ->assertInertia(fn (Assert $page) => $page
            ->component('organizations/show')
            ->where('organizationContext.id', $membership->organization_id)
            ->where('organizationContext.canManage', false));

    $this->get(route('organizations.show', $other->organization))->assertNotFound();
    $this->get(route('organizations.show', $suspended))->assertNotFound();
});

test('organization permissions derive from each membership role', function (OrganizationRole $role, bool $canManage) {
    $membership = OrganizationUser::factory()->create(['role' => $role]);
    $gate = Gate::forUser($membership->user);
    $other = Organization::factory()->create();

    expect($gate->allows('view', $membership->organization))->toBeTrue()
        ->and($gate->allows('manage', $membership->organization))->toBe($canManage)
        ->and($gate->allows('manage', $other))->toBeFalse();

    $this->actingAs($membership->user)
        ->get(route('organizations.memberships.index', $membership->organization))
        ->assertStatus($canManage ? 200 : 403);
})->with([
    'administrator' => [OrganizationRole::Administrator, true],
    'teacher' => [OrganizationRole::Teacher, false],
    'reviewer' => [OrganizationRole::Reviewer, false],
]);

test('an administrator can rename only their own organization', function () {
    $membership = OrganizationUser::factory()->administrator()->create();
    $other = Organization::factory()->create();

    $this->actingAs($membership->user)
        ->patch(route('organizations.update', $other), ['name' => 'Unauthorized'])
        ->assertNotFound();

    OrganizationUser::factory()->for($other)->for($membership->user)->create();

    $this->patch(route('organizations.update', $other), ['name' => 'Unauthorized'])
        ->assertForbidden();

    $this->patch(route('organizations.update', $membership->organization), [
        'name' => 'Sekolah Diperbarui',
        'status' => 'suspended',
    ])->assertRedirect(route('organizations.show', $membership->organization));

    expect($membership->organization->refresh()->name)->toBe('Sekolah Diperbarui')
        ->and($membership->organization->status)->toBe('active')
        ->and($other->refresh()->name)->not->toBe('Unauthorized');
});

test('an administrator can add existing accounts, update their roles, and revoke membership', function () {
    $administrator = OrganizationUser::factory()->administrator()->create();
    $organization = $administrator->organization;
    $user = User::factory()->create(['email' => 'teacher@example.com']);
    $memberIndex = route('organizations.memberships.index', $organization);
    $this->actingAs($administrator->user);

    $this->post(route('organizations.memberships.store', $organization), [
        'email' => 'Teacher@Example.com',
        'role' => OrganizationRole::Teacher->value,
    ])->assertRedirect($memberIndex);

    $member = $organization->memberships()->whereBelongsTo($user)->sole();
    expect($member->role)->toBe(OrganizationRole::Teacher);

    $this->postJson(route('organizations.memberships.store', $organization), [
        'email' => $user->email,
        'role' => OrganizationRole::Reviewer->value,
    ])->assertUnprocessable()->assertJsonValidationErrors('email');

    $this->patch(route('organizations.memberships.update', [$organization, $member]), [
        'role' => OrganizationRole::Reviewer->value,
    ])->assertRedirect($memberIndex);
    expect($member->refresh()->role)->toBe(OrganizationRole::Reviewer);

    $this->delete(route('organizations.memberships.destroy', [$organization, $member]))
        ->assertRedirect($memberIndex);

    $this->assertModelMissing($member);
    $this->actingAs($user)->get(route('organizations.show', $organization))->assertNotFound();
});

test('an administrator can create an account that can sign in and access its organization', function () {
    $administrator = OrganizationUser::factory()->administrator()->create();
    $organization = $administrator->organization;
    $password = 'member-test-password';

    $this->actingAs($administrator->user)->post(route('organizations.memberships.store-account', $organization), [
        'name' => 'Guru Baru',
        'email' => 'Guru.Baru@Example.com',
        'password' => $password,
        'password_confirmation' => $password,
        'role' => OrganizationRole::Teacher->value,
    ])->assertRedirect(route('organizations.memberships.index', $organization));

    $this->assertAuthenticatedAs($administrator->user);
    $newMember = User::query()->where('email', 'guru.baru@example.com')->sole();
    expect($newMember->name)->toBe('Guru Baru')
        ->and($newMember->password)->not->toBe($password)
        ->and(Hash::check($password, $newMember->password))->toBeTrue()
        ->and($organization->roleOf($newMember))->toBe(OrganizationRole::Teacher);

    $this->post(route('logout'))->assertRedirect();
    $this->post(route('login.store'), ['email' => $newMember->email, 'password' => $password])
        ->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($newMember);
    $this->get(route('organizations.show', $organization))->assertOk();
});

test('new member accounts reject registered emails and mismatched passwords', function () {
    $administrator = OrganizationUser::factory()->administrator()->create();
    $organization = $administrator->organization;
    $existing = User::factory()->create(['email' => 'existing@example.com']);
    $originalPasswordHash = $existing->password;
    $submit = route('organizations.memberships.store-account', $organization);
    $input = [
        'name' => 'Nama Baru',
        'email' => 'EXISTING@Example.com',
        'password' => 'member-test-password',
        'password_confirmation' => 'member-test-password',
        'role' => OrganizationRole::Reviewer->value,
    ];

    $this->actingAs($administrator->user)->postJson($submit, $input)
        ->assertUnprocessable()->assertJsonValidationErrors('email');
    $this->postJson($submit, [...$input, 'email' => 'new@example.com', 'password_confirmation' => 'different-password'])
        ->assertUnprocessable()->assertJsonValidationErrors('password');

    expect($existing->refresh()->password)->toBe($originalPasswordHash);
    $this->assertDatabaseCount('users', 2);
    $this->assertDatabaseCount('organization_users', 1);
});

test('only an administrator of the selected organization can create member accounts', function () {
    $administrator = OrganizationUser::factory()->administrator()->create();
    $teacher = OrganizationUser::factory()->for($administrator->organization)->create(['role' => OrganizationRole::Teacher]);
    $other = Organization::factory()->create();
    $submit = route('organizations.memberships.store-account', $administrator->organization);
    $input = [
        'name' => 'Akun Tanpa Izin',
        'email' => 'denied@example.com',
        'password' => 'member-test-password',
        'password_confirmation' => 'member-test-password',
        'role' => OrganizationRole::Administrator->value,
    ];

    $this->post($submit, $input)->assertRedirect(route('login'));
    $this->actingAs($teacher->user)->post($submit, $input)->assertForbidden();
    $this->actingAs($administrator->user)->post(route('organizations.memberships.store-account', $other), $input)
        ->assertNotFound();

    $this->assertDatabaseMissing('users', ['email' => $input['email']]);
    $this->assertDatabaseCount('organization_users', 2);
});

test('an administrator cannot change memberships belonging to another organization', function () {
    $administrator = OrganizationUser::factory()->administrator()->create();
    $other = OrganizationUser::factory()->create();
    $organization = $administrator->organization;

    $this->actingAs($administrator->user)
        ->patch(route('organizations.memberships.update', [$organization, $other]), [
            'role' => OrganizationRole::Administrator->value,
        ])->assertNotFound();

    $this->delete(route('organizations.memberships.destroy', [$organization, $other]))->assertNotFound();

    expect($other->refresh()->role)->toBe(OrganizationRole::Teacher);
});

test('the last administrator cannot be removed or demoted', function () {
    $administrator = OrganizationUser::factory()->administrator()->create();
    $organization = $administrator->organization;

    $this->actingAs($administrator->user)
        ->patchJson(route('organizations.memberships.update', [$organization, $administrator]), [
            'role' => OrganizationRole::Reviewer->value,
        ])->assertUnprocessable()->assertJsonValidationErrors('role');

    $this->deleteJson(route('organizations.memberships.destroy', [$organization, $administrator]))
        ->assertUnprocessable()->assertJsonValidationErrors('membership');

    expect($administrator->refresh()->role)->toBe(OrganizationRole::Administrator);
});

test('account deletion is refused while the user has an organization membership', function () {
    $membership = OrganizationUser::factory()->administrator()->create();

    $this->actingAs($membership->user)
        ->from(route('profile.edit'))
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHasErrors('password');

    $this->assertAuthenticatedAs($membership->user);
    $this->assertModelExists($membership);
});
