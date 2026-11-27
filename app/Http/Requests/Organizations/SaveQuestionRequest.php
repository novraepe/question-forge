<?php

namespace App\Http\Requests\Organizations;

use App\Actions\QuestionEditor\QuestionDraftRules;
use App\Models\Organization;
use App\Models\Question;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class SaveQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $question = $this->route('question');

        if ($question instanceof Question) {
            Gate::authorize('update', $question);
        } else {
            Gate::authorize('create', [Question::class, $this->route('organization')]);
        }

        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $organization = $this->route('organization');
        abort_unless($organization instanceof Organization, 404);

        return app(QuestionDraftRules::class)->for($organization, $this->input('question_type'), $this->route('question') instanceof Question);
    }
}
