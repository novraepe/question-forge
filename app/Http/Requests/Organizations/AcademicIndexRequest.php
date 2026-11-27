<?php

namespace App\Http\Requests\Organizations;

use Illuminate\Foundation\Http\FormRequest;

class AcademicIndexRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'in:active,inactive'],
        ];
    }

    /** @return array{search: string, status: string} */
    public function filters(): array
    {
        return [
            'search' => $this->string('search')->trim()->toString(),
            'status' => $this->string('status')->toString(),
        ];
    }
}
