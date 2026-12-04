<?php

namespace App\Actions\Ai;

use App\Actions\DocumentImport\ParseDocument;
use App\Actions\DocumentImport\RtfText;
use App\Models\QuestionType;

class WriteAiQuestionsRtf
{
    public function __construct(private ParseDocument $text, private AiCandidateAnswers $answerSummary) {}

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
            [$choices, $answer] = $this->answerSummary->summarize($type, $draft, $candidate['errors']);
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

    /** @param array<string, mixed>|null $document */
    private function plain(?array $document): string
    {
        return $document === null ? '' : $this->text->plain($document);
    }

    private function paragraph(string $text, string $style = ''): string
    {
        $escaped = RtfText::escape($text);

        return '{\\pard\\f0\\fs22\\sa100'.$style.' '.$escaped."\\par}\n";
    }
}
