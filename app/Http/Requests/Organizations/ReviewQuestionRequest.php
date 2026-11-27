<?php

namespace App\Http\Requests\Organizations;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewQuestionRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(['assign', 'comment', 'approve', 'request_revision'])],
            'reviewer_id' => ['required_if:action,assign', 'integer', 'min:1'],
            'comment' => ['required_if:action,comment,request_revision', 'nullable', 'string', 'max:3000'],
        ];
    }
}
