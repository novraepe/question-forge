<?php

namespace App\Http\Requests\Organizations;

use App\Models\Question;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class QuestionBankActionRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $single = $this->route('question') instanceof Question;

        return [
            'action' => ['required', Rule::in([
                'category', 'subject', 'tag', 'submit', 'archive', 'restore', 'approve_direct',
                ...($single ? ['share', 'replace_tags'] : []),
            ])],
            'question_ids' => $single ? ['prohibited'] : ['required', 'array', 'list', 'min:1', 'max:50'],
            'question_ids.*' => ['required', 'ulid', 'distinct:ignore_case'],
            'category_id' => ['present_if:action,category', 'nullable', 'ulid'],
            'subject_id' => ['present_if:action,subject', 'nullable', 'ulid'],
            'tag_ids' => ['present_if:action,replace_tags', 'required_if:action,tag', 'array', 'list', 'max:30'],
            'tag_ids.*' => ['required', 'ulid', 'distinct:ignore_case'],
            'user_ids' => ['present_if:action,share', 'array', 'list', 'max:50'],
            'user_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ];
    }

    /** @return list<string> */
    public function ulids(string $field): array
    {
        return array_values(array_map(strtolower(...), $this->array($field)));
    }
}
