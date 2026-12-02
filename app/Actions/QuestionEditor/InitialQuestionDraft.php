<?php

namespace App\Actions\QuestionEditor;

use App\Models\QuestionType;

class InitialQuestionDraft
{
    /** @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function handle(array $payload, QuestionType $type): array
    {
        $answers = $payload['answers'] ?? [];
        $config = $payload['config'] ?? [];
        $requiredCount = match ($type) {
            QuestionType::MultipleChoiceMultiple, QuestionType::MultipleChoiceSingle, QuestionType::TrueFalse => 2,
            QuestionType::ShortAnswer => 1,
            QuestionType::Essay, QuestionType::Matching => 0,
        };

        if ($type === QuestionType::TrueFalse && ! array_key_exists('correct_answer', $config)) {
            $config['correct_answer'] = null;
        }

        if ($type === QuestionType::Essay || $type === QuestionType::Matching) {
            $answers = [];
        }

        if ($type === QuestionType::Matching) {
            $config['shuffle_answers'] ??= true;
            $config['matching_pairs'] = array_pad($config['matching_pairs'] ?? [], 3, ['left' => '', 'right' => '']);
        }

        $answers = array_pad($answers, $requiredCount, []);
        $payload['content_json'] ??= ['type' => 'doc', 'content' => [['type' => 'paragraph']]];
        $payload['answers'] = array_map(fn (array $answer): array => [
            'answer_json' => $answer['answer_json'] ?? null,
            'answer_text' => $answer['answer_text'] ?? '',
            'feedback_json' => $answer['feedback_json'] ?? null,
            'fraction' => (string) ($answer['fraction'] ?? ($type === QuestionType::ShortAnswer ? '100' : '')),
        ], $answers);
        $payload['question_type'] = $type->value;
        $payload['config'] = (object) $config;

        return $payload;
    }
}
