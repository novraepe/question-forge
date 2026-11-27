<?php

namespace App\Http\Requests\Organizations;

use Illuminate\Foundation\Http\FormRequest;

class OrganizationUpdateRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'review_required' => ['sometimes', 'boolean'],
            'allow_import_ai' => ['sometimes', 'boolean'],
        ];
    }
}
