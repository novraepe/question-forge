<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\OrganizationRole;
use App\Models\Question;
use App\Models\QuestionStatus;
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

        return $role !== null && $question->organization->questions()->getQuery()
            ->visibleTo($user, $role)->whereKey($question->id)->exists()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function manage(User $user, Question $question): Response
    {
        $role = $question->organization->roleOf($user);

        if ($role === OrganizationRole::Administrator || ($role === OrganizationRole::Teacher && $question->created_by === $user->id)) {
            return Response::allow();
        }

        $visibility = $this->view($user, $question);

        return $visibility->denied() ? $visibility : Response::deny();
    }

    public function update(User $user, Question $question): Response
    {
        $access = $this->manage($user, $question);

        if ($access->denied()) {
            return $access;
        }

        return QuestionStatus::tryFrom($question->status)?->allowsEditing() === true ? Response::allow() : Response::deny();
    }

    public function review(User $user, Question $question): Response
    {
        $role = $question->organization->roleOf($user);

        if ($question->status === QuestionStatus::InReview->value
            && $role === OrganizationRole::Reviewer && $question->activeReviews()->where('assigned_to', $user->id)->exists()) {
            return Response::allow();
        }

        $visibility = $this->view($user, $question);

        return $visibility->denied() ? $visibility : Response::deny();
    }
}
