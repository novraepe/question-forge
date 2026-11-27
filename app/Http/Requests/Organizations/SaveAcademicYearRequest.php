<?php

namespace App\Http\Requests\Organizations;

use Illuminate\Foundation\Http\FormRequest;

class SaveAcademicYearRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'ends_on' => [
                'nullable',
                'date_format:Y-m-d',
                ...($this->filled('starts_on') ? ['after_or_equal:starts_on'] : []),
            ],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
