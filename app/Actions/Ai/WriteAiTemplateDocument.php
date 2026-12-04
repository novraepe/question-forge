<?php

namespace App\Actions\Ai;

use App\Actions\DocumentImport\ParseDocument;
use App\Actions\DocumentImport\RtfText;
use App\Actions\DocumentImport\TemplateText;
use App\Models\AiJob;
use App\Models\QuestionType;
use RuntimeException;
use ZipArchive;

class WriteAiTemplateDocument
{
    public function __construct(private ParseDocument $text) {}

    /** @return list<array<string, mixed>> */
    public function eligibleDrafts(AiJob $job): array
    {
        if (! $job->generationReady()) {
            return [];
        }

        $candidates = $job->output_payload['candidates'] ?? [];
        ksort($candidates, SORT_NUMERIC);

        return array_column($candidates, 'draft');
    }

    /** @param list<array<string, mixed>> $drafts */
    public function render(array $drafts, string $format): string
    {
        $paragraphs = [];
        foreach ($drafts as $draft) {
            array_push($paragraphs, ...$this->question($draft));
        }

        if ($format === 'rtf') {
            return '{\rtf1\ansi\ansicpg1252\uc1\deff0{\fonttbl{\f0 Arial;}}\f0\fs22'."\n"
                .implode('', array_map(fn (string $line): string => RtfText::escape($line)."\\par\n", $paragraphs))."}\n";
        }

        return $this->docx($paragraphs);
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return list<string>
     */
    private function question(array $draft): array
    {
        $type = QuestionType::from($draft['question_type']);
        $lines = [
            '[QUESTION]',
            TemplateText::EncodingMarker,
            'TYPE: '.strtoupper($type->value),
            'NAME: '.TemplateText::encode($draft['name']),
            'MARK: '.$draft['default_mark'],
            'PENALTY: '.($draft['penalty'] ?? '0'),
        ];

        foreach (['difficulty' => 'DIFFICULTY', 'bloom_level' => 'BLOOM'] as $field => $tag) {
            if (filled($draft[$field] ?? null)) {
                $lines[] = $tag.': '.$draft[$field];
            }
        }

        $config = $draft['config'] ?? [];
        if ($type->isMultipleChoice() || $type === QuestionType::Matching) {
            $lines[] = 'SHUFFLE: '.(($config['shuffle_answers'] ?? true) ? 'true' : 'false');
        } elseif ($type === QuestionType::ShortAnswer) {
            $lines[] = 'CASE_SENSITIVE: '.(($config['case_sensitive'] ?? false) ? 'true' : 'false');
        }

        $lines = [
            ...$lines,
            '',
            ...$this->quotedParagraphs($this->text->plain($draft['content_json'])),
            '',
            ...$this->answers($type, $draft['answers'] ?? [], $config),
        ];

        if (isset($draft['general_feedback_json'])) {
            $feedback = $this->text->plain($draft['general_feedback_json']);
            if (trim($feedback) !== '') {
                array_push($lines, '', 'FEEDBACK:', ...$this->quotedParagraphs($feedback));
            }
        }

        return [...$lines, '[END]', ''];
    }

    /**
     * @param  list<array<string, mixed>>  $answers
     * @param  array<string, mixed>  $config
     * @return list<string>
     */
    private function answers(QuestionType $type, array $answers, array $config): array
    {
        if ($type->isMultipleChoice()) {
            $lines = [];
            $keys = [];
            $fractions = [];
            foreach ($answers as $index => $answer) {
                $label = 'ABCDEFGHIJKL'[$index];
                $option = $this->text->plain($answer['answer_json']);
                [$first, $more] = array_pad(explode("\n", $option, 2), 2, null);
                $lines[] = $label.'. '.$first;
                if ($more !== null) {
                    array_push($lines, ...$this->quotedParagraphs($more));
                }
                if ((float) $answer['fraction'] > 0) {
                    $keys[] = $label;
                }
                $fractions[] = $label.'='.number_format((float) $answer['fraction'], 5, '.', '');
            }
            $lines[] = 'ANSWER: '.implode(', ', $keys);
            if ($type === QuestionType::MultipleChoiceMultiple) {
                $lines[] = 'FRACTIONS: '.implode(', ', $fractions);
            }

            return $lines;
        }

        if ($type === QuestionType::ShortAnswer) {
            $states = [];
            $fractions = [];
            foreach ($answers as $index => $answer) {
                $states[] = TemplateText::encode($answer['answer_text']);
                $fractions[] = ($index + 1).'='.number_format((float) $answer['fraction'], 5, '.', '');
            }

            return ['ANSWER: '.implode(' | ', $states), 'FRACTIONS: '.implode(', ', $fractions)];
        }

        if ($type === QuestionType::TrueFalse) {
            return ['ANSWER: '.($config['correct_answer'] ? 'TRUE' : 'FALSE')];
        }

        if ($type === QuestionType::Matching) {
            $lines = [];
            foreach ($config['matching_pairs'] as $pair) {
                $lines[] = 'PAIR: '.TemplateText::encode($pair['left']).' | '.TemplateText::encode($pair['right']);
            }

            return $lines;
        }

        return [];
    }

    /** @return list<string> */
    private function quotedParagraphs(string $text): array
    {
        return array_map(TemplateText::quoteParagraph(...), preg_split('/\R/u', $text) ?: [$text]);
    }

    /** @param list<string> $paragraphs */
    private function docx(array $paragraphs): string
    {
        $temporary = tmpfile();
        if ($temporary === false) {
            throw new RuntimeException('Unable to open the DOCX spool.');
        }

        try {
            $path = stream_get_meta_data($temporary)['uri'] ?? null;
            if (! is_string($path)) {
                throw new RuntimeException('Unable to locate the DOCX spool.');
            }

            $archive = new ZipArchive;
            if ($archive->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Unable to create the DOCX archive.');
            }

            $body = implode('', array_map(fn (string $line): string => '<w:p><w:r><w:t xml:space="preserve">'
                .htmlspecialchars($line, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8').'</w:t></w:r></w:p>', $paragraphs));
            $parts = [
                '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                    .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                    .'<Default Extension="xml" ContentType="application/xml"/>'
                    .'<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>',
                '_rels/.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                    .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>',
                'word/document.xml' => '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
                    .$body.'</w:body></w:document>',
            ];

            foreach ($parts as $entry => $content) {
                if (! $archive->addFromString($entry, $content)) {
                    $archive->close();
                    throw new RuntimeException('Unable to write the DOCX entry.');
                }
            }
            if (! $archive->close() || ($document = file_get_contents($path)) === false) {
                throw new RuntimeException('Unable to read the generated DOCX.');
            }

            return $document;
        } finally {
            fclose($temporary);
        }
    }
}
