<?php

namespace App\Http\Requests\Organizations;

use App\Models\QuestionStatus;
use App\Models\QuestionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FilterQuestionsRequest extends FormRequest
{
    public const array Sorts = [
        'updated_desc' => ['updated_at', 'desc'],
        'updated_asc' => ['updated_at', 'asc'],
        'created_desc' => ['created_at', 'desc'],
        'created_asc' => ['created_at', 'asc'],
        'name_asc' => ['name', 'asc'],
        'name_desc' => ['name', 'desc'],
    ];

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:150'],
            'subject_id' => ['nullable', 'ulid'],
            'category_id' => ['nullable', 'ulid'],
            'tag_id' => ['nullable', 'ulid'],
            'created_by' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::enum(QuestionStatus::class)],
            'question_type' => ['nullable', Rule::enum(QuestionType::class)],
            'difficulty' => ['nullable', Rule::in(['easy', 'medium', 'hard'])],
            'bloom_level' => ['nullable', Rule::in(['C1', 'C2', 'C3', 'C4', 'C5', 'C6'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($this->filled('from') ? ['after_or_equal:from'] : [])],
            'sort' => ['nullable', Rule::in(array_keys(self::Sorts))],
        ];
    }
}
