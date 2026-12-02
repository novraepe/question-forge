<?php

namespace App\Http\Requests\Organizations;

use App\Actions\Ai\AiGeneration;
use App\Actions\Ai\AiOutput;
use App\Models\AiTask;
use App\Models\Organization;
use App\Models\Question;
use App\Models\QuestionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
        $composition = $this->has('composition');
        $legacy = $generate && ! $composition;

        return [
            'task' => ['required', Rule::enum(AiTask::class)],
            'idempotency_key' => ['required', 'uuid'],
            'consent' => ['accepted'],
            'question_id' => [$generate ? 'prohibited' : 'required', 'ulid'],
            'subject_id' => ['bail', Rule::requiredIf($generate), 'nullable', 'ulid',
                Rule::exists('subjects', 'id')->where('organization_id', $organization->id)->where('is_active', true)],
            'topic' => [Rule::requiredIf($generate), 'nullable', 'string', 'max:255'],
            'composition' => $generate ? ['sometimes', 'required', 'array', 'list', 'between:1,'.AiGeneration::MaxQuestions] : ['prohibited'],
            'composition.*' => ['required', 'array:question_type,difficulty,cognitive_level,count,option_count'],
            'composition.*.question_type' => ['required', Rule::enum(QuestionType::class)],
            'composition.*.difficulty' => ['required', Rule::in(AiOutput::Difficulties)],
            'composition.*.cognitive_level' => ['required', Rule::in(array_keys(AiOutput::CognitiveLevels))],
            'composition.*.count' => ['required', 'integer', 'between:1,'.AiGeneration::MaxQuestions],
            'composition.*.option_count' => ['nullable', 'integer', 'between:2,12'],
            'mark_rules' => $generate ? ['sometimes', 'array:'.implode(',', AiOutput::Difficulties)] : ['prohibited'],
            'mark_rules.*' => ['array:'.implode(',', AiOutput::BloomLevels)],
            'mark_rules.*.*' => ['bail', 'nullable', 'numeric', 'decimal:0,5', 'between:0.00001,99999'],
            'question_type' => [$composition ? 'prohibited' : Rule::requiredIf($legacy), Rule::enum(QuestionType::class)->except(QuestionType::Matching)],
            'count' => [$composition ? 'prohibited' : Rule::requiredIf($legacy), 'nullable', 'integer', 'between:1,5'],
            'grade' => ['nullable', 'string', 'max:80'],
            'objectives' => ['nullable', 'string', 'max:1500'],
            'reference' => ['nullable', 'string', 'max:3500'],
            'instructions' => ['nullable', 'string', 'max:1000'],
            'language' => ['nullable', 'string', 'max:50'],
            'difficulty' => [$composition ? 'prohibited' : 'nullable', Rule::in(AiOutput::Difficulties)],
            'bloom_level' => [$composition ? 'prohibited' : 'nullable', Rule::in(AiOutput::BloomLevels)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'composition.*.option_count.integer' => 'Jumlah opsi harus berupa bilangan bulat.',
            'composition.*.option_count.between' => 'Jumlah opsi harus antara 2 dan 12.',
            'mark_rules.array' => 'Pilih tingkat kesulitan yang tersedia untuk pengaturan bobot.',
            'mark_rules.*.array' => 'Pilih level Bloom C1 sampai C6 untuk pengaturan bobot.',
            'mark_rules.*.*.numeric' => 'Bobot soal harus berupa angka.',
            'mark_rules.*.*.decimal' => 'Bobot soal boleh memiliki hingga lima angka desimal.',
            'mark_rules.*.*.between' => 'Bobot soal harus antara 0,00001 dan 99.999.',
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! $this->has('composition')) {
                return;
            }

            $seen = [];
            $total = 0;
            foreach ($this->input('composition') as $index => $row) {
                $optionCount = isset($row['option_count']) ? (int) $row['option_count'] : null;
                $type = QuestionType::from($row['question_type']);
                if ($optionCount !== null && ! $type->isMultipleChoice()) {
                    $validator->errors()->add("composition.{$index}.option_count", 'Jumlah opsi hanya berlaku untuk soal pilihan ganda.');
                } elseif ($optionCount === 2 && $type === QuestionType::MultipleChoiceMultiple) {
                    $validator->errors()->add("composition.{$index}.option_count", 'Pilihan ganda jamak memerlukan minimal 3 opsi.');
                }

                $key = implode(':', [$row['question_type'], $row['difficulty'], $row['cognitive_level'], $optionCount]);
                if (isset($seen[$key])) {
                    $validator->errors()->add("composition.{$index}.question_type", 'Kombinasi tipe, kesulitan, LOTS/HOTS, dan jumlah opsi ini sudah ada.');
                }
                $seen[$key] = true;
                $total += (int) $row['count'];
            }

            if ($total > AiGeneration::MaxQuestions) {
                $validator->errors()->add('composition', 'Jumlah seluruh soal maksimal 40.');
            }
        }];
    }
}
