<?php

namespace App\Http\Requests\Organizations;

use App\Actions\Ai\AiGeneration;
use App\Models\AiJob;
use App\Models\AiTask;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class SaveAiCandidatesRequest extends FormRequest
{
    public function authorize(): bool
    {
        $job = $this->route('aiJob');
        abort_unless($job instanceof AiJob && $job->task === AiTask::Generate, 404);
        Gate::authorize('view', $job);

        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'candidate_indices' => ['required', 'array', 'list', 'min:1', 'max:'.AiGeneration::MaxQuestions],
            'candidate_indices.*' => ['required', 'integer', 'min:0', 'max:'.(AiGeneration::MaxQuestions - 1), 'distinct'],
        ];
    }
}
