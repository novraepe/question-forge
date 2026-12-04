<?php

namespace App\Http\Requests\Organizations;

use App\Actions\QuestionBank\QuestionBankFilters;
use App\Models\QuestionStatus;
use App\Models\QuestionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FilterQuestionsRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [...self::filterRules($this->filled('from')), 'ai_job' => ['nullable', 'ulid']];
    }

    /** @return array<string, list<mixed>> */
    public static function filterRules(bool $fromPresent, string $prefix = ''): array
    {
        $rules = [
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
            'to' => ['nullable', 'date_format:Y-m-d', ...($fromPresent ? ['after_or_equal:'.$prefix.'from'] : [])],
            'sort' => ['nullable', Rule::in(array_keys(QuestionBankFilters::Sorts))],
        ];

        return array_combine(array_map(fn (string $field): string => $prefix.$field, array_keys($rules)), $rules);
    }
}
