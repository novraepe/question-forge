<?php

namespace Database\Factories;

use App\Actions\QuestionBank\QuestionRevisions;
use App\Models\Question;
use App\Models\QuestionRevision;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<QuestionRevision> */
class QuestionRevisionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'question_id' => Question::factory(),
            'version' => 1,
            'snapshot' => fn (array $attributes): array => app(QuestionRevisions::class)
                ->snapshot(Question::query()->where('id', $attributes['question_id'])->firstOrFail()),
            'status' => 'draft',
            'change_summary' => 'Versi awal',
        ];
    }
}
