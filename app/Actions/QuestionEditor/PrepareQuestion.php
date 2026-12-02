<?php

namespace App\Actions\QuestionEditor;

use App\Models\Organization;
use App\Models\Question;
use App\Models\QuestionType;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class PrepareQuestion
{
    public function __construct(private RenderRichText $renderer) {}

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, string>  $stagedUrls
     * @return array{attributes: array<string, mixed>, answers: list<array<string, mixed>>, mediaIds: list<string>}
     */
    public function handle(Organization $organization, User $user, array $input, ?Question $question, bool $lockMedia = false, array $stagedUrls = []): array
    {
        $type = QuestionType::from($input['question_type']);
        $config = $this->config($type, $input['config']);
        $prompt = $this->document($input['content_json'], $organization, 'content_json', required: true, stagedUrls: $stagedUrls);
        $generalFeedback = $this->document($input['general_feedback_json'] ?? null, $organization, 'general_feedback_json', stagedUrls: $stagedUrls);
        $mediaIds = [...$prompt['mediaIds'], ...$generalFeedback['mediaIds']];
        $answers = [];

        foreach ($input['answers'] ?? [] as $index => $answer) {
            $answerField = 'answers.'.$index;
            $statement = $this->document(
                $type->isMultipleChoice() ? $answer['answer_json'] : null,
                $organization,
                $answerField.'.answer_json',
                required: $type->isMultipleChoice(),
                stagedUrls: $stagedUrls,
            );
            $feedback = $this->document($answer['feedback_json'] ?? null, $organization, $answerField.'.feedback_json', stagedUrls: $stagedUrls);
            $mediaIds = [...$mediaIds, ...$statement['mediaIds'], ...$feedback['mediaIds']];
            $text = $type === QuestionType::TrueFalse ? ($index === 0 ? 'true' : 'false') : ($answer['answer_text'] ?? '');
            $fraction = $type === QuestionType::TrueFalse
                ? (100 * (int) (($index === 0) === $config['correct_answer']))
                : $answer['fraction'];

            $answers[] = [
                'answer_text' => $statement['html'] ?? trim($text),
                'answer_json' => $statement['json'],
                'fraction' => $fraction,
                'feedback' => $feedback['html'],
                'feedback_json' => $feedback['json'],
                'sort_order' => $index,
            ];
        }

        $this->validateFractions($type, $answers, $config);
        $mediaIds = array_values(array_unique($mediaIds));
        if (count($mediaIds) > 15) {
            throw ValidationException::withMessages(['media' => 'Gunakan maksimal 15 gambar pada satu soal.']);
        }

        $this->validateMedia($organization, $user, $question, array_values(array_diff($mediaIds, array_keys($stagedUrls))), $lockMedia);

        return [
            'attributes' => [
                'name' => $input['name'],
                'question_type' => $type,
                'subject_id' => $input['subject_id'] ?? null,
                'category_id' => $input['category_id'] ?? null,
                'content_json' => $prompt['json'],
                'question_text' => $prompt['html'],
                'config_json' => $config,
                'general_feedback_json' => $generalFeedback['json'],
                'general_feedback' => $generalFeedback['html'],
                'default_mark' => $input['default_mark'],
                'penalty' => $input['penalty'],
                'difficulty' => $input['difficulty'] ?? null,
                'bloom_level' => $input['bloom_level'] ?? null,
            ],
            'answers' => $answers,
            'mediaIds' => $mediaIds,
        ];
    }

    /**
     * @param  array<mixed>|null  $input
     * @param  array<string, string>  $stagedUrls
     * @return array{json: array<string, mixed>|null, html: string|null, mediaIds: list<string>}
     */
    private function document(?array $input, Organization $organization, string $field, bool $required = false, array $stagedUrls = []): array
    {
        $result = $input === null ? null : $this->renderer->handle($input, $organization, $field, $stagedUrls);

        if ($result === null || ! $result['hasContent']) {
            if ($required) {
                throw ValidationException::withMessages([$field => 'Isi teks atau unggah gambar terlebih dahulu.']);
            }

            return ['json' => null, 'html' => null, 'mediaIds' => []];
        }

        return ['json' => $result['json'], 'html' => $result['html'], 'mediaIds' => $result['mediaIds']];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function config(QuestionType $type, array $input): array
    {
        return match ($type) {
            QuestionType::MultipleChoiceSingle, QuestionType::MultipleChoiceMultiple => [
                'shuffle_answers' => (bool) $input['shuffle_answers'],
            ],
            QuestionType::Matching => [
                'shuffle_answers' => (bool) $input['shuffle_answers'],
                'matching_pairs' => array_map(fn (array $pair): array => [
                    'left' => trim($pair['left']),
                    'right' => trim($pair['right']),
                ], $input['matching_pairs']),
            ],
            QuestionType::TrueFalse => ['correct_answer' => (bool) $input['correct_answer']],
            QuestionType::ShortAnswer => ['case_sensitive' => (bool) $input['case_sensitive']],
            QuestionType::Essay => [
                'response_format' => $input['response_format'],
                'response_required' => (bool) $input['response_required'],
                'response_field_lines' => (int) $input['response_field_lines'],
                'attachments' => (int) $input['attachments'],
                'grader_info' => $input['grader_info'] ?? null,
            ],
        };
    }

    /**
     * @param  list<array<string, mixed>>  $answers
     * @param  array<string, mixed>  $config
     */
    private function validateFractions(QuestionType $type, array $answers, array $config): void
    {
        $positive = [];

        foreach ($answers as $answer) {
            $fraction = (int) round((float) $answer['fraction'] * 100_000);

            if ($fraction > 0) {
                $positive[] = $fraction;
            }
        }

        $full = 10_000_000;

        if ($type === QuestionType::MultipleChoiceSingle && $positive !== [$full]) {
            throw ValidationException::withMessages(['answers' => 'Pilihan ganda tunggal memerlukan satu jawaban bernilai 100% dan sisanya 0%.']);
        }

        if ($type === QuestionType::MultipleChoiceMultiple && (count($positive) < 2 || abs(array_sum($positive) - $full) > 5)) {
            throw ValidationException::withMessages(['answers' => 'Tentukan minimal dua jawaban bernilai positif dengan jumlah 100%. Bobot negatif dihitung terpisah.']);
        }

        if ($type === QuestionType::ShortAnswer) {
            if (! in_array($full, $positive, true)) {
                throw ValidationException::withMessages(['answers' => 'Jawaban singkat memerlukan minimal satu jawaban bernilai 100%.']);
            }

            $values = array_column($answers, 'answer_text');

            if (! $config['case_sensitive']) {
                $values = array_map(mb_strtolower(...), $values);
            }

            if (count(array_unique($values)) !== count($values)) {
                throw ValidationException::withMessages(['answers' => 'Setiap variasi jawaban singkat harus berbeda.']);
            }
        }
    }

    /** @param list<string> $ids */
    private function validateMedia(Organization $organization, User $user, ?Question $question, array $ids, bool $lock): void
    {
        if ($ids === []) {
            return;
        }

        $records = $organization->questionMedia()->whereIn('id', $ids)->orderBy('id');

        if ($lock) {
            $records->lockForUpdate();
        }

        $available = $records->get()->filter(fn ($media): bool => $media->availableFor($question, $user));

        if ($available->count() !== count($ids)) {
            throw ValidationException::withMessages(['media' => 'Ada gambar yang tidak tersedia untuk soal ini. Hapus atau unggah ulang gambar tersebut.']);
        }
    }
}
