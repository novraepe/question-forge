<?php

namespace App\Policies;

use App\Models\ExportJob;
use App\Models\Organization;
use App\Models\OrganizationRole;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ExportJobPolicy
{
    public function create(User $user, Organization $organization): bool
    {
        return in_array($organization->roleOf($user), [OrganizationRole::Administrator, OrganizationRole::Teacher], true);
    }

    public function view(User $user, ExportJob $job): Response
    {
        return $job->requested_by === $user->id && $this->create($user, $job->organization)
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
