<?php

namespace App\Actions\Ai;

use App\Actions\DocumentImport\ParseDocument;
use App\Models\QuestionType;

class WriteAiQuestionsRtf
{
    public function __construct(private ParseDocument $text) {}

    /** @param array<int, array{draft: array<string, mixed>, warnings: list<string>, errors: array<string, string>}> $candidates */
    public function render(array $candidates): string
    {
        $questions = [$this->paragraph('Naskah soal', '\\b\\fs32\\sa240')];
        $keys = [$this->paragraph('Kunci jawaban dan catatan guru', '\\b\\fs32\\sa240')];

        foreach (array_values($candidates) as $index => $candidate) {
            $draft = $candidate['draft'];
            $number = $index + 1;
            $type = QuestionType::from($draft['question_type']);
            $name = trim($draft['name']);
            $questions[] = $this->paragraph($number.'. '.($name === '' ? 'Soal' : $name), '\\b\\sb140');
            if (filled($draft['default_mark'] ?? null)) {
                $questions[] = $this->paragraph('Bobot '.$draft['default_mark'], '\\i');
            }
            $questions[] = $this->paragraph($this->plain($draft['content_json'] ?? null));
            [$choices, $answer] = $this->answers($type, $draft, $candidate['errors']);
            foreach ($choices as $choice) {
                $questions[] = $this->paragraph($choice, '\\li360');
            }
            $keys[] = $this->paragraph($number.'. '.$answer, '\\b\\sb140');
            $metadata = array_filter([
                match ($draft['difficulty'] ?? null) {
                    'easy' => 'Mudah',
                    'medium' => 'Sedang',
                    'hard' => 'Sulit',
                    default => null,
                },
                $draft['bloom_level'] ?? null,
            ]);
            if ($metadata !== []) {
                $keys[] = $this->paragraph(implode(' · ', $metadata), '\\i');
            }
            $feedback = $this->plain($draft['general_feedback_json'] ?? null);
            if ($feedback !== '') {
                $keys[] = $this->paragraph($feedback);
            }
            foreach (array_unique([...$candidate['warnings'], ...array_values($candidate['errors'])]) as $note) {
                $keys[] = $this->paragraph('• '.$note, '\\li360');
            }
        }

        return '{\\rtf1\\fromtext\\ansi\\ansicpg1252\\uc1\\deff0{\\fonttbl{\\f0\\fswiss Arial;}}'."\n"
            .'\\paperw11907\\paperh16840\\margl1440\\margr1440\\margt1200\\margb1200'."\n"
            .implode('', $questions)."\\page\n".implode('', $keys)."}\n";
    }

    /**
     * @param  array<string, mixed>  $draft
     * @param  array<string, string>  $errors
     * @return array{list<string>, string}
     */
    private function answers(QuestionType $type, array $draft, array $errors): array
    {
        $needsReview = 'Kunci perlu diperiksa';
        $config = $draft['config'] ?? [];
        if ($type === QuestionType::Essay) {
            return [[], 'Penilaian manual'];
        }
        if ($type === QuestionType::TrueFalse) {
            $correct = $config['correct_answer'] ?? null;

            return [['A. Benar', 'B. Salah'], match ($correct) {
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
                $choices[] = $letter.'. '.(isset($answer['answer_json']) ? $this->plain($answer['answer_json']) : ($answer['answer_text'] ?? ''));
                if (is_numeric($fraction) && (float) $fraction > 0) {
                    $correct[] = $letter.($type === QuestionType::MultipleChoiceMultiple ? ' ('.$fraction.'%)' : '');
                }
            } elseif (is_numeric($fraction) && (float) $fraction === 100.0) {
                $correct[] = $answer['answer_text'];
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

    /** @param array<string, mixed>|null $document */
    private function plain(?array $document): string
    {
        return $document === null ? '' : $this->text->plain($document);
    }

    private function paragraph(string $text, string $style = ''): string
    {
        $escaped = strtr($text, ["\r\n" => "\n", "\r" => "\n", '\\' => '\\\\', '{' => '\\{', '}' => '\\}']);
        $escaped = preg_replace_callback('/[^\x20-\x7e]/u', function (array $match): string {
            return match ($match[0]) {
                "\n" => '\\line ',
                "\t" => '\\tab ',
                default => $this->unicode($match[0]),
            };
        }, $escaped);

        return '{\\pard\\f0\\fs22\\sa100'.$style.' '.$escaped."\\par}\n";
    }

    private function unicode(string $character): string
    {
        $units = unpack('v*', mb_convert_encoding($character, 'UTF-16LE', 'UTF-8')) ?: [];
        $escape = '';
        foreach ($units as $unit) {
            $escape .= '\\u'.($unit > 32767 ? $unit - 65536 : $unit).'?';
        }

        return $escape;
    }
}
