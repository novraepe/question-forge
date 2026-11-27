<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\Question;
use App\Models\QuestionType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Question> */
class QuestionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $prompt = fake()->sentence();

        return [
            'organization_id' => Organization::factory(),
            'created_by' => User::factory(),
            'name' => fake()->words(3, true),
            'question_type' => QuestionType::Essay,
            'question_text' => '<p>'.e($prompt).'</p>',
            'content_json' => [
                'type' => 'doc',
                'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $prompt]]]],
            ],
            'config_json' => [
                'response_format' => 'editor',
                'response_required' => true,
                'response_field_lines' => 10,
                'attachments' => 0,
                'grader_info' => null,
            ],
            'default_mark' => 1,
            'penalty' => 0,
            'status' => 'draft',
            'version' => 1,
        ];
    }
}
