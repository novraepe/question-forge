<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\OrganizationRole;
use App\Models\Question;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class QuestionPolicy
{
    public function create(User $user, Organization $organization): bool
    {
        return in_array($organization->roleOf($user), [OrganizationRole::Administrator, OrganizationRole::Teacher], true);
    }

    public function view(User $user, Question $question): Response
    {
        $role = $question->organization->roleOf($user);

        return $role === OrganizationRole::Administrator
            || ($role === OrganizationRole::Teacher && $question->created_by === $user->id)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function update(User $user, Question $question): Response
    {
        $access = $this->view($user, $question);

        if ($access->denied()) {
            return $access;
        }

        return $question->status === 'draft' ? Response::allow() : Response::deny();
    }
}
