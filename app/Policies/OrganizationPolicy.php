<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\OrganizationRole;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class OrganizationPolicy
{
    public function view(User $user, Organization $organization): Response
    {
        return $organization->roleOf($user) !== null
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function manage(User $user, Organization $organization): bool
    {
        return $organization->roleOf($user) === OrganizationRole::Administrator;
    }
}
