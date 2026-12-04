<?php

namespace App\Actions\Ai;

use App\Actions\Ai\Providers\ProviderFailure;
use App\Actions\QuestionBank\QuestionRevisions;
use App\Actions\QuestionEditor\MapQuestionImages;
use App\Actions\QuestionEditor\PrepareQuestion;
use App\Actions\QuestionEditor\QuestionDraftRules;
use App\Actions\QuestionEditor\SaveQuestion;
use App\Models\AiJob;
use App\Models\AiTask;
use App\Models\Organization;
use App\Models\Question;
use App\Models\QuestionType;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class AiCandidates
{
    public function __construct(
        private QuestionDraftRules $rules,
        private PrepareQuestion $prepare,
        private SaveQuestion $save,
        private QuestionRevisions $revisions,
        private MapQuestionImages $images,
        private AiPrompt $prompt,
    ) {}

    /** @return array<string, mixed> */
    public function snapshot(Question $question): array
    {
        $snapshot = $this->revisions->snapshot($question);

        return [
            ...Arr::except($snapshot['question'], ['question_text', 'general_feedback', 'config_json']),
            'question_type' => $question->question_type->value,
            'config' => $question->config_json,
            'answers' => array_map(
                fn (array $answer): array => Arr::only($answer, ['answer_text', 'answer_json', 'fraction', 'feedback_json']),
                $snapshot['answers'],
            ),
        ];
    }

    /** @param array<string, mixed> $result
     * @param  array<string, mixed>|null  $generationContext
     * @return array<string, mixed>
     */
    public function normalize(AiJob $job, User $actor, array $result, ?array $generationContext = null): array
    {
        $input = $job->input_payload ?? [];

        if ($job->task === AiTask::Analyze) {
            return ['candidates' => [], 'report' => [
                ...$result,
                'findings' => array_slice($result['findings'], 0, 8),
                'similar' => $this->similarQuestions($job, $actor),
            ]];
        }

        if ($job->task === AiTask::Generate) {
            $input['context'] = $generationContext ?? $input['context'];
            if (count($result['questions']) !== $input['context']['count']) {
                throw new ProviderFailure('invalid_count', 'Jumlah soal dari provider berbeda dari permintaan.');
            }

            return ['candidates' => array_map(function (array $question) use ($job, $actor, $input): array {
                $candidate = $this->candidate($job, $actor, $this->generated($input, $question), $question['warnings']);
                if (($question['reference_status'] ?? null) === 'insufficient') {
                    $candidate['errors']['reference'] = 'Materi belum cukup untuk memastikan soal atau kunci. Tinjau dan koreksi sebelum menyimpan.';
                }

                return $candidate;
            }, $result['questions'])];
        }

        $source = $input['draft'];
        $draft = match ($job->task) {
            AiTask::Distractors => $this->addDistractors($source, $result['distractors'], $input['context']['count']),
            AiTask::Feedback => $this->applyFeedback($source, $result),
            AiTask::Rewrite => $this->rewrite($source, $result),
            AiTask::Bloom => [...$source, 'bloom_level' => $result['bloom_level'] ?? $source['bloom_level']],
        };

        return [
            'candidates' => $job->task === AiTask::Bloom && $result['bloom_level'] === null
                ? []
                : [$this->candidate($job, $actor, $draft, $result['warnings'])],
            'rationale' => $result['rationale'] ?? null,
            'warnings' => $result['warnings'],
        ];
    }

    /** @return array{draft: array<string, mixed>, warnings: list<string>, errors: array<string, string>} */
    public function find(AiJob $job, int $index): array
    {
        $candidate = $job->output_payload['candidates'][$index] ?? null;
        abort_unless(($job->generation_parts !== null || $job->status === 'completed') && $candidate !== null, 404);

        return $candidate;
    }

    /** @param array<string, mixed> $input
     * @return array{attributes: array<string, mixed>, answers: list<array<string, mixed>>, mediaIds: list<string>}
     */
    public function preview(AiJob $job, User $actor, array $input): array
    {
        return $this->prepare->handle($job->organization, $actor, $input, $job->question);
    }

    /** @param array<string, mixed> $input */
    public function accept(Organization $organization, AiJob $job, User $actor, int $index, array $input): Question
    {
        return $this->storeDraft($organization, $job, $actor, $index, $input)['question'];
    }

    /**
     * @param  list<int>  $indices
     * @return array{saved: list<int>, already_saved: list<int>, skipped: list<array{index: int, errors: list<string>}>}
     */
    public function acceptMany(Organization $organization, AiJob $job, User $actor, array $indices): array
    {
        if ($job->task === AiTask::Generate && ! $job->generationReady()) {
            throw ValidationException::withMessages(['ai' => 'Simpan draf tersedia setelah semua soal valid.']);
        }

        $result = ['saved' => [], 'already_saved' => [], 'skipped' => []];

        foreach ($indices as $index) {
            try {
                $draft = $this->storeDraft($organization, $job, $actor, $index, null);
                $result[$draft['created'] ? 'saved' : 'already_saved'][] = $index;
            } catch (ValidationException $exception) {
                $result['skipped'][] = [
                    'index' => $index, 'errors' => array_values(array_unique(Arr::flatten($exception->errors()))),
                ];
            } catch (NotFoundHttpException) {
                $result['skipped'][] = ['index' => $index, 'errors' => ['Kandidat sudah tidak tersedia.']];
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>|null  $input
     * @return array{question: Question, created: bool}
     */
    private function storeDraft(Organization $organization, AiJob $job, User $actor, int $index, ?array $input): array
    {
        return DB::transaction(function () use ($organization, $job, $actor, $index, $input): array {
            $scope = Organization::query()->lockForUpdate()->findOrFail($organization->id);
            $locked = $scope->aiJobs()->lockForUpdate()->findOrFail($job->id);
            $locked->setRelation('organization', $scope);
            Gate::forUser($actor)->authorize('view', $locked);

            $existing = $locked->accepted[$index] ?? null;

            if ($existing !== null) {
                return ['question' => $scope->questions()->findOrFail($existing), 'created' => false];
            }

            if ($locked->task === AiTask::Generate && ! $locked->generationReady()) {
                throw ValidationException::withMessages(['ai' => 'Simpan draf tersedia setelah semua soal valid.']);
            }

            $candidate = $this->find($locked, $index);
            if ($input === null && isset($candidate['errors']['reference'])) {
                throw ValidationException::withMessages(['reference' => $candidate['errors']['reference']]);
            }
            $input ??= $this->validateDraft($scope, $candidate['draft']);
            $source = $locked->question;
            $validated = $this->prepare->handle($scope, $actor, $input, $source, lockMedia: true);
            $newIds = [];

            if ($source !== null && $validated['mediaIds'] !== []) {
                $sourceMedia = $source->media()->whereKey($validated['mediaIds'])->get();

                foreach ($sourceMedia as $media) {
                    if (! Storage::disk($media->disk)->exists($media->path)) {
                        throw ValidationException::withMessages(['media' => 'Gambar dari soal sumber tidak ditemukan.']);
                    }

                    $copy = $scope->questionMedia()->create([
                        ...$media->only(['disk', 'path', 'original_name', 'mime_type', 'size_bytes', 'checksum']),
                        'uploaded_by' => $actor->id,
                    ]);
                    $newIds[$media->id] = $copy->id;
                }
            }

            $question = $this->save->handle($scope, $actor, $this->images->handle($input, $newIds));
            $accepted = $locked->accepted ?? [];
            $accepted[$index] = $question->id;
            $locked->update(['accepted' => $accepted]);

            return ['question' => $question, 'created' => true];
        }, attempts: 3);
    }

    /** @param array<string, mixed> $draft
     * @param  list<string>  $warnings
     * @return array{draft: array<string, mixed>, warnings: list<string>, errors: array<string, string>}
     */
    private function candidate(AiJob $job, User $actor, array $draft, array $warnings): array
    {
        $errors = [];

        try {
            $validated = $this->validateDraft($job->organization, $draft);
            $this->preview($job, $actor, $validated);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $errors[$field] = $messages[0];
            }
        }

        return ['draft' => $draft, 'warnings' => $warnings, 'errors' => $errors];
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array<string, mixed>
     */
    private function validateDraft(Organization $organization, array $draft): array
    {
        return Validator::make($draft, $this->rules->for($organization, $draft['question_type'] ?? null))->validate();
    }

    /** @param array{draft: array<string, mixed>, warnings: list<string>, errors: array<string, string>} $item
     * @return array{draft: array<string, mixed>, warnings: list<string>, errors: array<string, string>}
     */
    public function revalidateGenerated(AiJob $job, User $actor, array $item): array
    {
        $draft = $item['draft'];
        foreach (['default_mark' => [0.00001, 99999], 'penalty' => [0, 1]] as $field => [$min, $max]) {
            if (isset($draft[$field]) && is_numeric($draft[$field])) {
                $draft[$field] = $this->aiDecimal($draft[$field], $min, $max);
            }
        }
        $candidate = $this->candidate($job, $actor, $draft, $item['warnings']);
        if (isset($item['errors']['reference'])) {
            $candidate['errors']['reference'] = $item['errors']['reference'];
        }

        return $candidate;
    }

    private function aiDecimal(int|float|string $value, float $min, float $max): string
    {
        $number = (float) $value;

        return is_finite($number) && $number >= $min && $number <= $max
            ? rtrim(rtrim(number_format($number, 5, '.', ''), '0'), '.')
            : (string) $value;
    }

    /** @param array<string, mixed> $input
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function generated(array $input, array $result): array
    {
        $type = QuestionType::from($input['context']['question_type']);
        foreach (['difficulty', 'bloom_level'] as $field) {
            if (isset($input['context'][$field]) && $result[$field] !== $input['context'][$field]) {
                throw new ProviderFailure('composition_mismatch', 'Kesulitan atau level Bloom tidak sesuai permintaan.');
            }
        }
        $requestedOptions = $input['context']['option_count'] ?? null;
        $actualOptions = count($result['answers']);
        if ($requestedOptions !== null && $actualOptions !== $requestedOptions) {
            throw new ProviderFailure('invalid_option_count', "AI menghasilkan {$actualOptions} opsi. Jumlah yang diminta adalah {$requestedOptions}.");
        }
        if ($type->isMultipleChoice()) {
            $options = array_map(fn (array $answer): string => mb_strtolower(trim($answer['text'])), $result['answers']);
            if (count(array_unique($options)) !== $actualOptions) {
                throw new ProviderFailure('duplicate_options', 'Opsi jawaban harus berbeda.');
            }
        }

        $answers = array_map(fn (array $answer): array => [
            'answer_json' => $type->isMultipleChoice() ? $this->document($answer['text']) : null,
            'answer_text' => $type->isMultipleChoice() ? '' : trim($answer['text']),
            'fraction' => $answer['fraction'] === null ? '' : (string) $answer['fraction'],
            'feedback_json' => $this->document($answer['feedback']),
        ], $result['answers']);

        $config = match ($type) {
            QuestionType::MultipleChoiceSingle, QuestionType::MultipleChoiceMultiple => ['shuffle_answers' => true],
            QuestionType::TrueFalse => ['correct_answer' => $result['correct_answer']],
            QuestionType::ShortAnswer => ['case_sensitive' => false],
            QuestionType::Matching => [
                'shuffle_answers' => true,
                'matching_pairs' => array_map(fn (array $pair): array => [
                    'left' => trim($pair['left']), 'right' => trim($pair['right']),
                ], $result['matching_pairs']),
            ],
            QuestionType::Essay => [
                'response_format' => 'editor', 'response_required' => true,
                'response_field_lines' => 10, 'attachments' => 0, 'grader_info' => null,
            ],
        };

        if ($type === QuestionType::TrueFalse) {
            $answers = [['feedback_json' => null], ['feedback_json' => null]];
        }

        if ($type === QuestionType::Essay || $type === QuestionType::Matching) {
            $answers = [];
        }

        $difficulty = $result['difficulty'];
        $bloomLevel = $result['bloom_level'];
        $customMark = $difficulty !== null && $bloomLevel !== null
            ? ($input['mark_rules'][$difficulty][$bloomLevel] ?? null)
            : null;

        return [
            'name' => trim($result['name']),
            'question_type' => $type->value,
            'subject_id' => $input['subject_id'],
            'category_id' => null,
            'content_json' => $this->document($result['prompt']),
            'general_feedback_json' => $this->document($result['general_feedback']),
            'default_mark' => $customMark ?? (isset($input['mark_total']) ? '1' : $this->aiDecimal($result['default_mark'], 0.00001, 99999)),
            'penalty' => '0',
            'difficulty' => $difficulty,
            'bloom_level' => $bloomLevel,
            'config' => $config,
            'answers' => $answers,
        ];
    }

    /** @param array<string, mixed> $draft
     * @param  list<array{text: string, feedback: string|null}>  $suggestions
     * @return array<string, mixed>
     */
    private function addDistractors(array $draft, array $suggestions, int $count): array
    {
        $seen = [];
        $originalCount = count($draft['answers']);

        foreach ($draft['answers'] as $answer) {
            $seen[mb_strtolower($this->prompt->text($answer['answer_text'], 6000))] = true;
        }

        foreach (array_slice($suggestions, 0, $count) as $suggestion) {
            $text = trim($suggestion['text']);
            $key = mb_strtolower($text);

            if ($text === '' || isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $draft['answers'][] = [
                'answer_json' => $this->document($text), 'answer_text' => '', 'fraction' => '0',
                'feedback_json' => $this->document($suggestion['feedback']),
            ];
        }

        if (count($draft['answers']) === $originalCount) {
            throw new ProviderFailure('no_suggestions', 'Provider tidak memberikan usulan pengecoh yang baru.');
        }

        return $draft;
    }

    /** @param array<string, mixed> $draft
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function applyFeedback(array $draft, array $result): array
    {
        $draft['general_feedback_json'] = $this->document($result['general_feedback']);
        $positions = [];

        foreach ($result['answer_feedback'] as $feedback) {
            $index = $feedback['position'] - 1;

            if (! isset($draft['answers'][$index]) || isset($positions[$index])) {
                throw new ProviderFailure('invalid_position', 'Umpan balik AI menunjuk pilihan jawaban yang tidak valid.');
            }

            $positions[$index] = true;
            $draft['answers'][$index]['feedback_json'] = $this->document($feedback['text']);
        }

        return $draft;
    }

    /**
     * @param  array<string, mixed>  $draft
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function rewrite(array $draft, array $result): array
    {
        $visuals = array_values(array_filter(
            $draft['content_json']['content'] ?? [],
            fn (array $node): bool => in_array($node['type'], ['image', 'table'], true),
        ));
        $document = $this->document($result['prompt']);
        if ($document !== null) {
            array_push($document['content'], ...$visuals);
        }

        return [
            ...$draft, 'name' => trim($result['name']), 'content_json' => $document,
            'difficulty' => $result['difficulty'] ?? $draft['difficulty'],
        ];
    }

    /** @return array<string, mixed>|null */
    private function document(?string $text): ?array
    {
        if ($text === null || trim($text) === '') {
            return null;
        }

        return ['type' => 'doc', 'content' => array_map(
            fn (string $line): array => $line === '' ? ['type' => 'paragraph'] : [
                'type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $line]],
            ],
            preg_split('/\R/u', trim($text)) ?: [],
        )];
    }

    /** @return list<array{id: string, name: string, score: int}> */
    private function similarQuestions(AiJob $job, User $actor): array
    {
        $source = $job->question;
        $role = $job->organization->roleOf($actor);

        if ($source === null || $role === null) {
            return [];
        }

        $terms = $this->terms($job->input_payload['context']['question']['prompt'] ?? '');

        if ($terms === []) {
            return [];
        }

        $records = $job->organization->questions()->getQuery()->visibleTo($actor, $role)
            ->whereKeyNot($source->id)->where('question_type', $source->question_type)
            ->latest('updated_at')->orderByDesc('id')->limit(250)->get(['id', 'name', 'question_text']);
        $matches = [];

        foreach ($records as $other) {
            $otherTerms = $this->terms($other->question_text);
            $score = (int) round(100 * count(array_intersect_key($terms, $otherTerms)) / count($terms + $otherTerms));

            if ($score >= 80) {
                $matches[] = ['id' => $other->id, 'name' => $other->name, 'score' => $score];
            }
        }

        return array_slice(Arr::sortDesc($matches, 'score'), 0, 3);
    }

    /** @return array<string, true> */
    private function terms(string $html): array
    {
        $text = mb_strtolower($this->prompt->text($html, 4500));
        $words = preg_split('/[^\p{L}\p{N}]+/u', $text, flags: PREG_SPLIT_NO_EMPTY) ?: [];

        return array_fill_keys($words, true);
    }
}
