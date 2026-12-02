<?php

namespace App\Actions\Organizations;

use App\Models\Organization;
use App\Models\OrganizationRole;
use App\Models\OrganizationUser;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class ManageOrganizationMembers
{
    public function add(Organization $organization, string $email, OrganizationRole $role): void
    {
        DB::transaction(function () use ($organization, $email, $role): void {
            $user = User::query()->where('email', $email)->lockForUpdate()->first();
            $lockedOrganization = $this->lockForManagement($organization);

            if ($user === null) {
                throw ValidationException::withMessages(['email' => 'Akun dengan email ini belum terdaftar.']);
            }

            if ($lockedOrganization->memberships()->whereBelongsTo($user)->exists()) {
                throw ValidationException::withMessages(['email' => 'Pengguna ini sudah menjadi anggota organisasi.']);
            }

            $this->attach($lockedOrganization, $user, $role);
        });
    }

    public function createAccount(
        Organization $organization,
        string $name,
        string $email,
        #[SensitiveParameter] string $password,
        OrganizationRole $role,
    ): void {
        $passwordHash = Hash::make($password);

        DB::transaction(function () use ($organization, $name, $email, $passwordHash, $role): void {
            try {
                $user = User::query()->create(['name' => $name, 'email' => $email, 'password' => $passwordHash]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['email' => 'Akun dengan email ini sudah terdaftar.']);
            }

            $this->attach($this->lockForManagement($organization), $user, $role);
        }, attempts: 3);
    }

    public function changeRole(Organization $organization, OrganizationUser $membership, OrganizationRole $role): bool
    {
        return DB::transaction(function () use ($organization, $membership, $role): bool {
            $lockedOrganization = $this->lockForManagement($organization);
            $member = $lockedOrganization->memberships()->findOrFail($membership->id);

            if ($role !== OrganizationRole::Administrator) {
                $this->ensureAnotherAdministrator($lockedOrganization, $member, 'role');
            }

            $member->update(['role' => $role]);

            return Gate::allows('manage', $lockedOrganization);
        });
    }

    public function remove(Organization $organization, OrganizationUser $membership): bool
    {
        return DB::transaction(function () use ($organization, $membership): bool {
            $lockedOrganization = $this->lockForManagement($organization);
            $member = $lockedOrganization->memberships()->findOrFail($membership->id);

            $this->ensureAnotherAdministrator($lockedOrganization, $member, 'membership');
            $member->delete();

            return Gate::allows('manage', $lockedOrganization);
        });
    }

    private function lockForManagement(Organization $organization): Organization
    {
        $lockedOrganization = Organization::query()->lockForUpdate()->findOrFail($organization->id);

        Gate::authorize('manage', $lockedOrganization);

        return $lockedOrganization;
    }

    private function attach(Organization $organization, User $user, OrganizationRole $role): void
    {
        $organization->memberships()->create([
            'user_id' => $user->id,
            'role' => $role,
            'joined_at' => now(),
        ]);
    }

    private function ensureAnotherAdministrator(Organization $organization, OrganizationUser $membership, string $field): void
    {
        if ($membership->role === OrganizationRole::Administrator
            && ! $organization->memberships()
                ->whereKeyNot($membership->id)
                ->where('role', OrganizationRole::Administrator)
                ->exists()) {
            throw ValidationException::withMessages([$field => 'Organisasi harus memiliki minimal satu administrator.']);
        }
    }
}
