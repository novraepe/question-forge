<?php

namespace App\Policies;

use App\Models\AiJob;
use App\Models\Question;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

class AiJobPolicy
{
    public function view(User $user, AiJob $job): Response
    {
        $gate = Gate::forUser($user);

        return $job->user_id === $user->id
            && $gate->allows('create', [Question::class, $job->organization])
            && ($job->question === null || $gate->allows('view', $job->question))
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
