<?php

namespace App\Http\Requests\Organizations;

use App\Models\Question;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

class StoreQuestionMediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', [Question::class, $this->route('organization')]);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'image' => [
                'required',
                File::image()->max('5mb')->dimensions(Rule::dimensions()->maxWidth(4096)->maxHeight(4096)),
                'mimes:png,jpg,jpeg,gif,webp',
                'extensions:png,jpg,jpeg,gif,webp',
            ],
        ];
    }
}
