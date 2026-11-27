<?php

namespace App\Http\Requests\Organizations;

use App\Actions\MoodleExport\ManageMoodleExports;
use App\Models\ExportJob;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreExportJobRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', [ExportJob::class, $this->route('organization')]);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $filterRules = FilterQuestionsRequest::filterRules($this->filled('filters.from'), 'filters.');
        $filterKeys = array_map(fn (string $rule): string => substr($rule, strlen('filters.')), array_keys($filterRules));

        return [
            'mode' => ['required', Rule::in(['selection', 'filter', 'category'])],
            'question_ids' => ['required_if:mode,selection', 'prohibited_unless:mode,selection', 'array', 'list', 'min:1', 'max:'.ManageMoodleExports::MaxQuestions],
            'question_ids.*' => ['required', 'ulid', 'distinct:ignore_case'],
            'category_id' => ['required_if:mode,category', 'prohibited_unless:mode,category', 'ulid'],
            'filters' => ['prohibited_unless:mode,filter', 'array:'.implode(',', $filterKeys)],
            ...$filterRules,
        ];
    }
}
