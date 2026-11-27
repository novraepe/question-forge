<?php

namespace App\Http\Requests\Organizations;

use App\Actions\QuestionEditor\QuestionDraftRules;
use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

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

        return app(QuestionDraftRules::class)->for($organization, $this->input('question_type'), requireVersion: true);
    }
}
