<?php

namespace App\Actions\MoodleExport;

use App\Models\QuestionType;
use XMLWriter;

class WriteMoodleXml
{
    public const string Version = 'moodle-5.1-v1';

    public const int MaxBytes = 32 * 1024 * 1024;

    private int $embeddedBytes = 0;

    public function start(string $path): XMLWriter
    {
        $this->embeddedBytes = 0;
        $xml = new XMLWriter;
        if (! $xml->openUri($path)) {
            throw new \RuntimeException('Unable to open the Moodle XML spool.');
        }

        $xml->startDocument('1.0', 'UTF-8');
        $xml->setIndent(true);
        $xml->startElement('quiz');

        return $xml;
    }

    public function category(XMLWriter $xml, string $path): void
    {
        $xml->startElement('question');
        $xml->writeAttribute('type', 'category');
        $this->field($xml, 'category', $path);
        $xml->endElement();
    }

    /**
     * @param  array{type: QuestionType, category: string, attributes: array<string, mixed>, answers: list<array<string, mixed>>, tags: list<string>, assets: array<string, string>, warnings: list<array{question_id: string|null, name: string|null, field: string, message: string}>}  $question
     * @return array{type: string, name: string, category: string, fractions: list<string>, settings: array<string, string>, pairs: list<array{left: string, right: string}>}
     */
    public function question(XMLWriter $xml, array $question): array
    {
        $type = $question['type'];
        $moodleType = $this->type($type);
        $fields = $question['attributes'];
        $config = $fields['config_json'];
        $assets = $question['assets'];
        $xml->startElement('question');
        $xml->writeAttribute('type', $moodleType);
        $this->field($xml, 'name', $fields['name']);
        $this->field($xml, 'questiontext', $fields['question_text'], 'html', $assets);
        $this->field($xml, 'generalfeedback', $fields['general_feedback'] ?? '', 'html', $assets);
        $settings = [
            'defaultgrade' => (string) $fields['default_mark'],
            'penalty' => (string) $fields['penalty'],
            'hidden' => '0',
            ...match ($type) {
                QuestionType::MultipleChoiceSingle, QuestionType::MultipleChoiceMultiple => [
                    'single' => $type === QuestionType::MultipleChoiceSingle ? 'true' : 'false',
                    'shuffleanswers' => $config['shuffle_answers'] ? '1' : '0',
                    'answernumbering' => 'abc',
                ],
                QuestionType::ShortAnswer => ['usecase' => $config['case_sensitive'] ? '1' : '0'],
                QuestionType::Matching => ['shuffleanswers' => $config['shuffle_answers'] ? 'true' : 'false'],
                QuestionType::Essay => [
                    'responseformat' => $config['response_format'],
                    'responserequired' => $config['response_required'] ? '1' : '0',
                    'responsefieldlines' => (string) $config['response_field_lines'],
                    'attachments' => (string) $config['attachments'],
                    'attachmentsrequired' => '0',
                ],
                QuestionType::TrueFalse => [],
            },
        ];

        foreach ($settings as $tag => $value) {
            $xml->writeElement($tag, $value);
        }

        if ($type === QuestionType::Essay) {
            $this->field($xml, 'graderinfo', $config['grader_info'] ?? '', 'plain_text');
        }

        foreach ($config['matching_pairs'] ?? [] as $pair) {
            $xml->startElement('subquestion');
            $xml->writeAttribute('format', 'plain_text');
            $xml->writeElement('text', $pair['left']);
            $this->field($xml, 'answer', $pair['right']);
            $xml->endElement();
        }

        foreach ($question['answers'] as $answer) {
            $xml->startElement('answer');
            $xml->writeAttribute('fraction', $answer['fraction']);
            $xml->writeAttribute('format', $type->isMultipleChoice() ? 'html' : 'plain_text');
            $xml->writeElement('text', $answer['answer_text']);
            if ($type->isMultipleChoice()) {
                $this->files($xml, $answer['answer_text'], $assets);
            }
            $this->field($xml, 'feedback', $answer['feedback'] ?? '', 'html', $assets);
            $xml->endElement();
        }

        if ($question['tags'] !== []) {
            $xml->startElement('tags');
            foreach ($question['tags'] as $tag) {
                $this->field($xml, 'tag', $tag);
            }
            $xml->endElement();
        }

        $xml->endElement();

        return [
            'type' => $moodleType, 'name' => $fields['name'], 'category' => $question['category'],
            'fractions' => array_column($question['answers'], 'fraction'), 'settings' => $settings,
            'pairs' => $config['matching_pairs'] ?? [],
        ];
    }

    private function type(QuestionType $type): string
    {
        return match ($type) {
            QuestionType::MultipleChoiceSingle, QuestionType::MultipleChoiceMultiple => 'multichoice',
            QuestionType::TrueFalse => 'truefalse',
            QuestionType::ShortAnswer => 'shortanswer',
            QuestionType::Essay => 'essay',
            QuestionType::Matching => 'matching',
        };
    }

    /** @param array<string, string> $assets */
    private function field(XMLWriter $xml, string $tag, string $value, ?string $format = null, array $assets = []): void
    {
        $xml->startElement($tag);
        if ($format !== null) {
            $xml->writeAttribute('format', $format);
        }
        $xml->writeElement('text', $value);
        $this->files($xml, $value, $assets);
        $xml->endElement();
    }

    /** @param array<string, string> $assets */
    private function files(XMLWriter $xml, string $html, array $assets): void
    {
        foreach ($assets as $name => $bytes) {
            if (str_contains($html, '<img src="@@PLUGINFILE@@/'.$name.'"')) {
                $this->embeddedBytes += 4 * intdiv(strlen($bytes) + 2, 3);
                if ($this->embeddedBytes > self::MaxBytes) {
                    throw new ExportValidationFailure([
                        ExportValidationFailure::issue('file', 'Ukuran XML melebihi 32 MiB. Pecah pilihan soal menjadi beberapa ekspor.'),
                    ]);
                }

                $xml->startElement('file');
                $xml->writeAttribute('name', $name);
                $xml->writeAttribute('path', '/');
                $xml->writeAttribute('encoding', 'base64');
                $xml->text(base64_encode($bytes));
                $xml->endElement();
            }
        }
    }
}
