<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\OrganizationRole;
use App\Models\OrganizationUser;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<OrganizationUser> */
class OrganizationUserFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'user_id' => User::factory(),
            'role' => OrganizationRole::Teacher,
            'joined_at' => now(),
        ];
    }

    public function administrator(): static
    {
        return $this->state(['role' => OrganizationRole::Administrator]);
    }
}
