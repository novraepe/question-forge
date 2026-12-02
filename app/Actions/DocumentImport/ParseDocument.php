<?php

namespace App\Actions\DocumentImport;

use App\Models\QuestionType;

class ParseDocument
{
    public const string Version = 'template-1.0';

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @return list<array{blocks: list<array<string, mixed>>, warnings: list<string>, inferredType?: string|null}>
     */
    public function sections(array $blocks): array
    {
        $sections = [];
        $current = [];
        $inside = false;

        foreach ($blocks as $block) {
            $marker = strtoupper($this->marker($block));

            if ($marker === '[QUESTION]') {
                if ($current !== []) {
                    $this->addSection($sections, $current, [$inside ? 'Penanda [END] belum ditulis.' : 'Bagian ini berada di luar template soal.']);
                }
                $current = [];
                $inside = true;
            } elseif ($marker === '[END]' && $inside) {
                $this->addSection($sections, $current, []);
                $current = [];
                $inside = false;
            } else {
                $current[] = $block;
            }
        }

        if ($sections !== [] || $inside) {
            $this->addSection($sections, $current, [$inside ? 'Penanda [END] belum ditulis.' : 'Bagian ini berada di luar template soal.']);

            return $sections;
        }

        $numbered = [];
        $current = [];
        $starts = count(array_filter($blocks, fn (array $block): bool => preg_match('/^\d{1,3}[.)]\s+\S/u', $this->marker($block)) === 1));

        foreach ($blocks as $block) {
            if ($starts >= 2 && preg_match('/^\d{1,3}[.)]\s+/u', $this->marker($block), $prefix) === 1) {
                $this->addSection($numbered, $current, ['Periksa batas soal dari penomoran.']);
                $current = [];
                $block = $this->stripPrefix($block, mb_strlen($prefix[0]));
            }

            $current[] = $block;
        }

        $this->addSection($numbered, $current, [$starts >= 2 ? 'Periksa batas soal dari penomoran.' : 'Batas soal belum dapat dipastikan. Gunakan template atau koreksi bagian ini.']);

        return $numbered;
    }

    /**
     * @param  list<array{blocks: list<array<string, mixed>>, warnings: list<string>}>  $sections
     * @param  list<array<string, mixed>>  $blocks
     * @param  list<string>  $warnings
     */
    private function addSection(array &$sections, array $blocks, array $warnings): void
    {
        if (array_filter($blocks, fn (array $block): bool => $this->hasContent($block)) !== []) {
            if (count($sections) >= 150) {
                throw new InvalidImportDocument('Maksimal 150 bagian soal per dokumen. Bagi dokumen ini.');
            }

            $sections[] = ['blocks' => $blocks, 'warnings' => $warnings];
        }
    }

    /**
     * @param  array{blocks: list<array<string, mixed>>, warnings: list<string>, inferredType?: string|null}  $section
     * @return array{raw_content: array<string, mixed>, parsed_payload: array<string, mixed>, answer_key_status: string, warnings: list<string>}
     */
    public function candidate(array $section, int $index): array
    {
        $metadata = [];
        $options = [];
        $body = [];
        $feedback = [];
        $warnings = $section['warnings'];
        $mode = 'body';
        $type = QuestionType::tryFrom($section['inferredType'] ?? '');

        foreach ($section['blocks'] as $block) {
            $text = $this->marker($block);

            if (preg_match('/^(TYPE|NAME|MARK|PENALTY|CASE_SENSITIVE|SHUFFLE|ANSWER|DIFFICULTY|BLOOM|FEEDBACK)\s*:\s*(.*)$/iu', $text, $capture) === 1) {
                $field = strtoupper($capture[1]);

                if ($field === 'FEEDBACK') {
                    $mode = 'feedback';

                    if ($capture[2] !== '') {
                        $feedback[] = $this->stripPrefix($block, mb_strlen($text) - mb_strlen($capture[2]));
                    }
                } else {
                    $metadata[$field][] = $capture[2];
                    $mode = 'body';

                    if ($field === 'TYPE') {
                        $type = QuestionType::tryFrom(strtolower(str_replace([' ', '-'], '_', $capture[2])));
                    }
                }

                continue;
            }

            if ($mode !== 'feedback' && ($type === null || $type->isMultipleChoice())
                && preg_match('/^([A-L])[.)]\s+\S/iu', $text, $label) === 1
                && preg_match('/^[A-L][.)]\s+/iu', $text, $prefix) === 1) {
                $mode = strtoupper($label[1]);

                if (isset($options[$mode])) {
                    $warnings[] = 'Penanda pilihan '.$mode.' muncul lebih dari sekali.';
                    $metadata['OPTION_DUPLICATE'][] = $mode;
                }

                $options[$mode][] = $this->stripPrefix($block, mb_strlen($prefix[0]));

                continue;
            }

            if ($mode === 'feedback') {
                $feedback[] = $block;
            } elseif ($mode === 'body') {
                $body[] = $block;
            } else {
                $options[$mode][] = $block;
            }
        }

        if (count($metadata['TYPE'] ?? []) > 1 || $type === QuestionType::Matching) {
            $type = null;
        }

        if ($type === null) {
            $warnings[] = 'Tipe soal belum diketahui. Pilih tipe saat koreksi.';
            if ($options !== []) {
                array_push($body, ...array_merge(...array_values($options)));
            }
        }

        $key = trim($metadata['ANSWER'][0] ?? '');
        $keyStatus = $type === QuestionType::Essay ? 'not_applicable' : ($key === '' ? 'missing' : 'found');

        if ($type !== QuestionType::Essay && (count($metadata['ANSWER'] ?? []) > 1 || isset($metadata['OPTION_DUPLICATE']))) {
            $keyStatus = 'ambiguous';
        }

        $answers = [];
        $config = [];

        if ($type?->isMultipleChoice()) {
            $keys = array_values(array_unique(array_map('trim', explode(',', strtoupper($key)))));
            if ($keyStatus === 'found' && (array_diff($keys, array_keys($options)) !== []
                || ($type === QuestionType::MultipleChoiceSingle ? count($keys) !== 1 : count($keys) < 2))) {
                $keyStatus = 'ambiguous';
            }

            $keyCount = count($keys);
            $credit = round(100 / $keyCount, 5);
            $credited = 0;
            foreach ($options as $label => $choice) {
                $fraction = '';
                if ($keyStatus === 'found') {
                    $fraction = in_array($label, $keys, true)
                        ? number_format(++$credited === $keyCount ? 100 - $credit * ($keyCount - 1) : $credit, 5, '.', '')
                        : '0';
                }
                $answers[] = ['answer_json' => $this->document($choice), 'fraction' => $fraction];
            }
            $config = ['shuffle_answers' => strtolower($metadata['SHUFFLE'][0] ?? 'true') !== 'false'];
        } elseif ($type === QuestionType::TrueFalse) {
            $boolean = match (strtoupper($key)) {
                'TRUE', 'BENAR' => true,
                'FALSE', 'SALAH' => false,
                default => null,
            };
            if ($keyStatus === 'found' && $boolean === null) {
                $keyStatus = 'ambiguous';
            }
            $config = ['correct_answer' => $keyStatus === 'found' ? $boolean : null];
            $answers = [['feedback_json' => null], ['feedback_json' => null]];
        } elseif ($type === QuestionType::ShortAnswer) {
            foreach ($keyStatus === 'found' ? explode('|', $key) : [''] as $text) {
                $answers[] = ['answer_text' => trim($text), 'fraction' => $keyStatus === 'found' ? '100' : ''];
            }
            $config = ['case_sensitive' => strtolower($metadata['CASE_SENSITIVE'][0] ?? 'false') === 'true'];
        } elseif ($type === QuestionType::Essay) {
            $config = ['response_format' => 'editor', 'response_required' => true, 'response_field_lines' => 10, 'attachments' => 0, 'grader_info' => null];
        }

        if ($keyStatus === 'missing') {
            $warnings[] = 'Kunci jawaban tidak ditemukan. Isi kunci secara manual.';
        } elseif ($keyStatus === 'ambiguous') {
            $warnings[] = 'Kunci atau pilihan jawaban ambigu. Tetapkan kunci secara manual.';
        }

        return [
            'raw_content' => ['text' => implode("\n", array_map($this->plain(...), $section['blocks']))],
            'parsed_payload' => [
                'name' => $metadata['NAME'][0] ?? 'Soal '.$index,
                'question_type' => $type?->value,
                'content_json' => $this->document($body),
                'general_feedback_json' => $feedback === [] ? null : $this->document($feedback),
                'default_mark' => $metadata['MARK'][0] ?? '1',
                'penalty' => $metadata['PENALTY'][0] ?? '0',
                'difficulty' => $metadata['DIFFICULTY'][0] ?? null,
                'bloom_level' => $metadata['BLOOM'][0] ?? null,
                'config' => $config,
                'answers' => $answers,
            ],
            'answer_key_status' => $keyStatus,
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    /** @param array<string, mixed> $block */
    public function plain(array $block): string
    {
        return match ($block['type']) {
            'text' => (string) ($block['text'] ?? ''),
            'image' => '[Gambar]',
            'hardBreak' => "\n",
            'doc' => implode("\n", array_map($this->plain(...), $block['content'] ?? [])),
            default => implode(in_array($block['type'], ['table', 'tableRow', 'tableCell', 'tableHeader'], true) ? ' | ' : '',
                array_map($this->plain(...), $block['content'] ?? [])),
        };
    }

    /** @param array<string, mixed> $block */
    private function hasContent(array $block): bool
    {
        return trim($this->plain($block), " \t\n\r|") !== '';
    }

    /** @param array<string, mixed> $block */
    private function marker(array $block): string
    {
        return in_array($block['type'], ['paragraph', 'heading'], true) ? trim($this->plain($block)) : '';
    }

    /** @param array<string, mixed> $block
     * @return array<string, mixed>
     */
    private function stripPrefix(array $block, int $length): array
    {
        $length += mb_strlen($this->plain($block)) - mb_strlen(ltrim($this->plain($block)));
        $content = [];

        foreach ($block['content'] ?? [] as $run) {
            if ($length > 0 && $run['type'] === 'text') {
                $original = $run['text'];
                $run['text'] = mb_substr($original, $length);
                $length = max(0, $length - mb_strlen($original));
            }

            if ($run['type'] !== 'text' || $run['text'] !== '') {
                $content[] = $run;
            }
        }

        $block['content'] = $content;

        return $block;
    }

    /** @param list<array<string, mixed>> $blocks
     * @return array{type: 'doc', content: list<array<string, mixed>>}
     */
    private function document(array $blocks): array
    {
        while ($blocks !== [] && ! $this->hasContent($blocks[0])) {
            array_shift($blocks);
        }

        while ($blocks !== [] && ! $this->hasContent($blocks[array_key_last($blocks)])) {
            array_pop($blocks);
        }

        return ['type' => 'doc', 'content' => $blocks === [] ? [['type' => 'paragraph']] : $blocks];
    }
}
