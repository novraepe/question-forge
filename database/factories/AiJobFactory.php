<?php

namespace Database\Factories;

use App\Actions\Ai\AiPrompt;
use App\Models\AiJob;
use App\Models\AiTask;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<AiJob> */
class AiJobFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'user_id' => User::factory(),
            'idempotency_key' => (string) Str::uuid(),
            'task' => AiTask::Generate,
            'provider' => 'openai',
            'model' => 'example-model',
            'prompt_version' => AiPrompt::Version,
            'status' => 'queued',
        ];
    }
}
