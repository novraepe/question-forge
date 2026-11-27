<?php

namespace App\Actions\Organizations;

use App\Models\Organization;
use App\Models\OrganizationRole;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateOrganizationWithAdministrator
{
    public function handle(string $name, string $slug, string $email): Organization
    {
        return DB::transaction(function () use ($name, $slug, $email): Organization {
            $administrator = User::query()->where('email', $email)->lockForUpdate()->first();

            if ($administrator === null) {
                throw ValidationException::withMessages(['email' => 'Akun administrator belum terdaftar.']);
            }

            try {
                $organization = Organization::query()->create(['name' => $name, 'slug' => $slug]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['slug' => 'Slug organisasi sudah digunakan.']);
            }

            $organization->memberships()->create([
                'user_id' => $administrator->id,
                'role' => OrganizationRole::Administrator,
                'joined_at' => now(),
            ]);

            return $organization;
        });
    }
}
