<?php

namespace App\Policies;

use App\Models\ImportBatch;
use App\Models\OrganizationRole;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ImportBatchPolicy
{
    public function view(User $user, ImportBatch $batch): Response
    {
        $role = $batch->organization->roleOf($user);

        return $role === OrganizationRole::Administrator
            || ($role === OrganizationRole::Teacher && $batch->uploaded_by === $user->id)
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
