<?php

namespace Database\Factories;

use App\Models\Question;
use App\Models\QuestionAnswer;
use App\Models\QuestionType;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<QuestionAnswer> */
class QuestionAnswerFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'question_id' => Question::factory()->state([
                'question_type' => QuestionType::ShortAnswer,
                'config_json' => ['case_sensitive' => false],
            ]),
            'answer_text' => fake()->word(),
            'fraction' => '100',
            'sort_order' => 0,
        ];
    }
}
