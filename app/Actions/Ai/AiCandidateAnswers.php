<?php

namespace App\Actions\Ai;

use App\Actions\DocumentImport\ParseDocument;
use App\Models\QuestionType;

class AiCandidateAnswers
{
    public function __construct(private ParseDocument $text) {}

    /**
     * @param  array<string, mixed>  $draft
     * @param  array<string, string>  $errors
     * @return array{list<string>, string}
     */
    public function summarize(QuestionType $type, array $draft, array $errors): array
    {
        $needsReview = 'Kunci perlu diperiksa';
        $config = $draft['config'] ?? [];
        if ($type === QuestionType::Essay) {
            return [[], 'Penilaian manual'];
        }
        if ($type === QuestionType::TrueFalse) {
            $correct = $config['correct_answer'] ?? null;

            return [['A. Benar', 'B. Salah'], match ($this->hasErrorsFor($errors, 'config.correct_answer') ? null : $correct) {
                true => 'A. Benar',
                false => 'B. Salah',
                default => $needsReview,
            }];
        }
        if ($type === QuestionType::Matching) {
            $pairs = array_values($config['matching_pairs'] ?? []);
            $choices = ['Kolom A'];
            $matches = [];
            foreach ($pairs as $index => $pair) {
                $choices[] = ($index + 1).'. '.$pair['left'];
                $matches[] = ($index + 1).'–'.$this->optionLabel(count($pairs) - 1 - $index);
            }
            $choices[] = 'Kolom B';
            foreach (array_reverse($pairs) as $index => $pair) {
                $choices[] = $this->optionLabel($index).'. '.$pair['right'];
            }

            return [$choices, $matches === [] || $this->hasErrorsFor($errors, 'config.matching_pairs') ? $needsReview : implode(', ', $matches)];
        }

        $choices = [];
        $correct = [];
        $complete = true;
        foreach (array_values($draft['answers'] ?? []) as $index => $answer) {
            $fraction = $answer['fraction'] ?? null;
            $complete = $complete && is_numeric($fraction);
            if ($type->isMultipleChoice()) {
                $letter = $this->optionLabel($index);
                $choices[] = $letter.'. '.(isset($answer['answer_json']) ? $this->text->plain($answer['answer_json']) : ($answer['answer_text'] ?? ''));
                if (is_numeric($fraction) && (float) $fraction > 0) {
                    $correct[] = $letter.($type === QuestionType::MultipleChoiceMultiple ? ' ('.$fraction.'%)' : '');
                }
            } elseif (is_numeric($fraction) && (float) $fraction > 0) {
                $correct[] = ($answer['answer_text'] ?? '').((float) $fraction === 100.0 ? '' : ' ('.$fraction.'%)');
            }
        }

        return [$choices, $complete && ! $this->hasErrorsFor($errors, 'answers') && $correct !== [] ? implode(', ', $correct) : $needsReview];
    }

    private function optionLabel(int $index): string
    {
        return 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'[$index] ?? (string) ($index + 1);
    }

    /** @param array<string, string> $errors */
    private function hasErrorsFor(array $errors, string $field): bool
    {
        return array_any(array_keys($errors), fn (string $key): bool => $key === $field || str_starts_with($key, $field.'.'));
    }
}
