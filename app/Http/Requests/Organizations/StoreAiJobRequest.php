<?php

namespace App\Http\Requests\Organizations;

use App\Actions\Ai\AiOutput;
use App\Models\AiTask;
use App\Models\Organization;
use App\Models\Question;
use App\Models\QuestionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreAiJobRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', [Question::class, $this->route('organization')]);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $organization = $this->route('organization');
        abort_unless($organization instanceof Organization, 404);
        $generate = $this->input('task') === AiTask::Generate->value;

        return [
            'task' => ['required', Rule::enum(AiTask::class)],
            'idempotency_key' => ['required', 'uuid'],
            'consent' => ['accepted'],
            'question_id' => [$generate ? 'prohibited' : 'required', 'ulid'],
            'subject_id' => ['bail', Rule::requiredIf($generate), 'nullable', 'ulid',
                Rule::exists('subjects', 'id')->where('organization_id', $organization->id)->where('is_active', true)],
            'topic' => [Rule::requiredIf($generate), 'nullable', 'string', 'max:255'],
            'question_type' => [Rule::requiredIf($generate), Rule::enum(QuestionType::class)],
            'count' => [Rule::requiredIf($generate), 'nullable', 'integer', 'between:1,5'],
            'grade' => ['nullable', 'string', 'max:80'],
            'objectives' => ['nullable', 'string', 'max:1500'],
            'reference' => ['nullable', 'string', 'max:3500'],
            'instructions' => ['nullable', 'string', 'max:1000'],
            'language' => ['nullable', 'string', 'max:50'],
            'difficulty' => ['nullable', Rule::in(AiOutput::Difficulties)],
            'bloom_level' => ['nullable', Rule::in(AiOutput::BloomLevels)],
        ];
    }
}
