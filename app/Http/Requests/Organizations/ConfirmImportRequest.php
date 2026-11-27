<?php

namespace App\Http\Requests\Organizations;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ConfirmImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('view', $this->route('import'));

        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'list', 'min:1', 'max:30'],
            'items.*' => ['required', 'array:id,version'],
            'items.*.id' => ['required', 'ulid', 'distinct:ignore_case'],
            'items.*.version' => ['required', 'integer', 'min:1'],
        ];
    }
}
