<?php

namespace App\Http\Requests\Organizations;

use App\Actions\QuestionEditor\QuestionDraftRules;
use App\Models\Organization;
use App\Models\QuestionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SaveImportItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('view', $this->route('import'));

        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $organization = $this->route('organization');
        abort_unless($organization instanceof Organization, 404);

        return [
            ...app(QuestionDraftRules::class)->for($organization, $this->input('question_type'), requireVersion: true),
            'question_type' => ['required', Rule::in(QuestionType::documentImportValues())],
        ];
    }
}
