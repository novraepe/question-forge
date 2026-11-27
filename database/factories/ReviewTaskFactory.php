<?php

namespace Database\Factories;

use App\Models\Question;
use App\Models\QuestionStatus;
use App\Models\ReviewTask;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ReviewTask> */
class ReviewTaskFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'question_id' => Question::factory()->state(['status' => QuestionStatus::InReview->value]),
            'assigned_to' => User::factory(),
            'status' => QuestionStatus::InReview->value,
        ];
    }
}
