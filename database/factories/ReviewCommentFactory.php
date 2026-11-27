<?php

namespace Database\Factories;

use App\Models\ReviewComment;
use App\Models\ReviewTask;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ReviewComment> */
class ReviewCommentFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['review_task_id' => ReviewTask::factory(), 'body' => fake()->sentence()];
    }
}
