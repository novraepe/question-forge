<?php

namespace App\Http\Requests\Organizations;

use App\Actions\Ai\AiGeneration;
use App\Actions\Ai\AiGenerationTopics;
use App\Actions\Ai\AiOutput;
use App\Actions\Ai\AiPrompt;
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
        $multipleTopics = $generate && $this->has('topics');
        $legacy = $generate && ! $composition;

        return [
            'task' => ['required', Rule::enum(AiTask::class)],
            'idempotency_key' => ['required', 'uuid'],
            'consent' => ['accepted'],
            'ai_connection_id' => [$generate ? 'required_with:ai_model' : 'prohibited', 'nullable', 'string', 'regex:/\A(?:legacy|[0-7][0-9a-hjkmnp-tv-z]{25})\z/'],
            'ai_model' => [$generate ? 'required_with:ai_connection_id' : 'prohibited', 'nullable', 'string', 'max:255'],
            'question_id' => [$generate ? 'prohibited' : 'required', 'ulid'],
            'subject_id' => ['bail', Rule::requiredIf($generate), 'nullable', 'ulid',
                Rule::exists('subjects', 'id')->where('organization_id', $organization->id)->where('is_active', true)],
            'topic' => [$multipleTopics ? 'prohibited' : Rule::requiredIf($generate), 'nullable', 'string', 'max:255'],
            'topics' => $generate ? ['sometimes', 'required', 'array', 'list', 'between:1,'.AiGenerationTopics::MaxTopics] : ['prohibited'],
            'topics.*' => ['required', 'array:id,name,scope'],
            'topics.*.id' => ['required', 'integer', 'between:1,2147483647', 'distinct'],
            'topics.*.name' => ['required', 'string', 'max:255', 'distinct:ignore_case'],
            'topics.*.scope' => ['nullable', 'string', 'max:1500'],
            'reference_sources' => $multipleTopics ? ['sometimes', 'array', 'list', 'max:'.AiGenerationTopics::MaxReferences] : ['prohibited'],
            'reference_sources.*' => ['required', 'array:topic_id,text'],
            'reference_sources.*.topic_id' => ['nullable', 'integer', 'between:1,2147483647'],
            'reference_sources.*.text' => ['required', 'string', 'max:'.AiGenerationTopics::MaxReferenceCharacters],
            'composition' => $generate ? [...($multipleTopics ? [] : ['sometimes']), 'required', 'array', 'list', 'between:1,'.AiGeneration::MaxQuestions] : ['prohibited'],
            'composition.*' => ['required', 'array:question_type,difficulty,cognitive_level,count,option_count,topic_id'],
            'composition.*.topic_id' => [$multipleTopics ? 'required' : 'prohibited', 'integer', 'between:1,2147483647'],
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
            'composition.*.topic_id.required' => 'Pilih topik untuk baris komposisi ini.',
            'topics.*.name.distinct' => 'Setiap topik harus memiliki nama berbeda.',
            'reference_sources.*.text.max' => 'Satu kutipan maksimal 12.000 karakter.',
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
            $topicPositions = [];
            foreach ($this->input('topics', []) as $index => $topic) {
                $topicPositions[(int) $topic['id']] = $index;
            }
            $usedTopics = [];
            $total = 0;
            foreach ($this->input('composition') as $index => $row) {
                $topicId = isset($row['topic_id']) ? (int) $row['topic_id'] : null;
                if ($topicId !== null && ! isset($topicPositions[$topicId])) {
                    $validator->errors()->add("composition.{$index}.topic_id", 'Pilih topik yang masih tersedia.');
                } elseif ($topicId !== null) {
                    $usedTopics[$topicId] = true;
                }

                $optionCount = isset($row['option_count']) ? (int) $row['option_count'] : null;
                $type = QuestionType::from($row['question_type']);
                if ($optionCount !== null && ! $type->isMultipleChoice()) {
                    $validator->errors()->add("composition.{$index}.option_count", 'Jumlah opsi hanya berlaku untuk soal pilihan ganda.');
                } elseif ($optionCount === 2 && $type === QuestionType::MultipleChoiceMultiple) {
                    $validator->errors()->add("composition.{$index}.option_count", 'Pilihan ganda jamak memerlukan minimal 3 opsi.');
                }

                $key = implode(':', [$topicId, $row['question_type'], $row['difficulty'], $row['cognitive_level'], $optionCount]);
                if (isset($seen[$key])) {
                    $validator->errors()->add("composition.{$index}.question_type", 'Kombinasi tipe, kesulitan, LOTS/HOTS, dan jumlah opsi ini sudah ada.');
                }
                $seen[$key] = true;
                $total += (int) $row['count'];
            }

            if ($total > AiGeneration::MaxQuestions) {
                $validator->errors()->add('composition', 'Jumlah seluruh soal maksimal 40.');
            }

            foreach (array_diff_key($topicPositions, $usedTopics) as $index) {
                $validator->errors()->add("topics.{$index}.name", 'Tambahkan minimal satu soal untuk topik ini.');
            }
            $this->checkReferenceLengths($validator, $topicPositions);
        }];
    }

    /** @param array<int, int> $topicPositions */
    private function checkReferenceLengths(Validator $validator, array $topicPositions): void
    {
        if ($topicPositions === []) {
            return;
        }

        $prompt = app(AiPrompt::class);
        $shared = mb_strlen($prompt->redact($this->string('reference')->toString(), 3500));
        $lengths = [];
        foreach ($this->input('reference_sources', []) as $index => $source) {
            $length = mb_strlen($prompt->redact($source['text']));
            if (! isset($source['topic_id'])) {
                $shared += $length;

                continue;
            }

            $topicId = (int) $source['topic_id'];
            if (! isset($topicPositions[$topicId])) {
                $validator->errors()->add("reference_sources.{$index}.topic_id", 'Pilih topik yang masih tersedia atau gunakan untuk semua topik.');

                continue;
            }
            $lengths[$topicId] = ($lengths[$topicId] ?? 0) + $length;
        }

        foreach ($topicPositions as $topicId => $index) {
            if ($shared + ($lengths[$topicId] ?? 0) > AiGenerationTopics::MaxReferenceCharacters) {
                $validator->errors()->add("topics.{$index}.reference", 'Ringkas referensi bersama atau khusus topik agar totalnya maksimal 12.000 karakter.');
            }
        }
    }
}
