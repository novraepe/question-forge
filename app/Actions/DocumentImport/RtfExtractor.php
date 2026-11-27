<?php

namespace App\Actions\DocumentImport;

class RtfExtractor implements DocumentExtractor
{
    private const array Ignored = [
        'fonttbl', 'colortbl', 'stylesheet', 'info', 'generator', 'listtable', 'listoverridetable',
        'header', 'headerl', 'headerr', 'footer', 'footerl', 'footerr', 'fldinst', 'datastore', 'themedata',
        'nonshppict', 'xmlnstbl', 'pntext', 'listtext',
    ];

    /** @var list<array<string, mixed>> */
    private array $runs = [];

    /** @var list<array<string, mixed>> */
    private array $cells = [];

    /** @var list<array<string, mixed>> */
    private array $cell = [];

    /** @var list<array<string, mixed>> */
    private array $rows = [];

    private bool $inTable = false;

    public function inspect(string $path): void
    {
        $header = @file_get_contents($path, length: 40);

        if ($header === false || preg_match('/\A\{\\\\rtf1(?![a-z0-9])/i', ltrim($header, "\xEF\xBB\xBF \r\n\t")) !== 1) {
            throw new InvalidImportDocument('Tanda tangan berkas RTF tidak valid.');
        }
    }

    public function extract(string $path): ExtractedDocument
    {
        $this->inspect($path);
        $source = @file_get_contents($path);

        if ($source === false) {
            throw new InvalidImportDocument('Berkas RTF tidak dapat dibaca.');
        }

        return (new self)->read(ltrim($source, "\xEF\xBB\xBF \r\n\t"));
    }

    private function read(string $source): ExtractedDocument
    {
        $document = new ExtractedDocument;
        $state = ['skip' => false, 'unicode' => 1, 'marks' => []];
        $groups = [];
        $position = 0;
        $skip = 0;
        $encoding = 'Windows-1252';
        $pictureDepth = null;
        $picture = '';
        $surrogate = null;

        while ($position < strlen($source)) {
            $character = $source[$position++];

            if ($character === '{') {
                if (count($groups) >= 100) {
                    throw new InvalidImportDocument('Struktur grup RTF terlalu dalam.');
                }

                $groups[] = $state;

                continue;
            }

            if ($character === '}') {
                if ($groups === []) {
                    throw new InvalidImportDocument('Struktur grup RTF tidak seimbang.');
                }

                if ($pictureDepth === count($groups)) {
                    $bytes = $picture !== '' && strlen($picture) % 2 === 0 && ctype_xdigit($picture) ? hex2bin($picture) : false;
                    $image = $bytes === false ? null : $document->image($bytes, 'Gambar RTF');

                    if ($image !== null) {
                        if ($this->runs !== []) {
                            $this->paragraph($document);
                        }

                        $this->block($image, $document);
                    } elseif ($bytes === false) {
                        $document->warn('Gambar RTF tidak dapat dibaca.');
                    }

                    $pictureDepth = null;
                    $picture = '';
                }

                $state = array_pop($groups);

                continue;
            }

            if ($character === "\r" || $character === "\n") {
                continue;
            }

            if ($groups === []) {
                if (str_contains(" \t", $character)) {
                    continue;
                }

                throw new InvalidImportDocument('Ada data di luar grup utama RTF.');
            }

            if ($character !== '\\') {
                if (preg_match('/\G[^{}\\\\\r\n]{0,4095}/', $source, $parts, 0, $position)) {
                    $character .= $parts[0];
                    $position += strlen($parts[0]);
                }

                if ($state['skip']) {
                    continue;
                }

                if ($pictureDepth !== null) {
                    $picture .= preg_replace('/\s+/', '', $character);
                    if (strlen($picture) > 10 * 1024 * 1024) {
                        throw new InvalidImportDocument('Gambar RTF melebihi batas ukuran.');
                    }

                    continue;
                }

                $trim = min($skip, strlen($character));
                $skip -= $trim;
                $this->text($this->decode(substr($character, $trim), $encoding), $state['marks']);

                continue;
            }

            if (preg_match('/\G([a-z]+)(-?\d+)? ?/i', $source, $parts, 0, $position) !== 1) {
                if ($position === strlen($source)) {
                    throw new InvalidImportDocument('Kontrol RTF terpotong.');
                }

                $symbol = $source[$position++];
                $text = match ($symbol) {
                    '\\', '{', '}' => $symbol,
                    '~' => "\u{00A0}",
                    '_' => "\u{2011}",
                    "'" => $this->hexCharacter($source, $position, $encoding),
                    default => '',
                };

                if ($symbol === '*') {
                    if (preg_match('/\G\\\\shppict\b/i', $source, offset: $position) !== 1) {
                        $state['skip'] = true;
                    }
                } elseif (! $state['skip'] && $pictureDepth === null) {
                    if ($skip > 0) {
                        $skip--;
                    } else {
                        $this->text($text, $state['marks']);
                    }
                }

                continue;
            }

            $position += strlen($parts[0]);
            $control = strtolower($parts[1]);
            $value = isset($parts[2]) ? (int) $parts[2] : null;

            if ($control === 'bin') {
                if ($value === null || $value < 0 || $position + $value > strlen($source)) {
                    throw new InvalidImportDocument('Blok biner RTF rusak.');
                }

                if ($pictureDepth !== null && ! $state['skip']) {
                    if (strlen($picture) + $value * 2 > 10 * 1024 * 1024) {
                        throw new InvalidImportDocument('Gambar RTF melebihi batas ukuran.');
                    }
                    $picture .= bin2hex(substr($source, $position, $value));
                }

                $position += $value;

                continue;
            }

            if ($control === 'object' || $control === 'objdata') {
                $document->warn('Objek tertanam pada RTF dilewati.');
                $state['skip'] = true;
            }

            if (in_array($control, self::Ignored, true)) {
                $state['skip'] = true;
            }

            if ($state['skip']) {
                continue;
            }

            if ($control === 'pict') {
                $pictureDepth = count($groups);

                continue;
            }

            if ($pictureDepth !== null) {
                continue;
            }

            $format = ['b' => 'bold', 'i' => 'italic', 'ul' => 'underline', 'strike' => 'strike'][$control] ?? null;

            if ($format !== null) {
                $state['marks'][$format] = $value !== 0;

                continue;
            }

            switch ($control) {
                case 'ansicpg':
                    $encoding = match ($value) {
                        65001 => 'UTF-8', 1250 => 'Windows-1250', 1251 => 'Windows-1251', default => 'Windows-1252',
                    };
                    break;
                case 'uc':
                    $state['unicode'] = max(0, min($value ?? 1, 8));
                    break;
                case 'u':
                    $unit = ($value ?? 0) & 0xFFFF;
                    if ($unit >= 0xD800 && $unit <= 0xDBFF) {
                        $surrogate = $unit;
                    } else {
                        $code = $surrogate !== null && $unit >= 0xDC00 && $unit <= 0xDFFF
                            ? 0x10000 + (($surrogate - 0xD800) << 10) + $unit - 0xDC00 : $unit;
                        $surrogate = null;
                        $this->text(mb_chr($code, 'UTF-8') ?: '', $state['marks']);
                    }
                    $skip = $state['unicode'];
                    break;
                case 'plain':
                    $state['marks'] = [];
                    break;
                case 'ulnone':
                    $state['marks']['underline'] = false;
                    break;
                case 'tab':
                    $this->text("\t", $state['marks']);
                    break;
                case 'line':
                    $this->runs[] = ['type' => 'hardBreak'];
                    break;
                case 'trowd':
                case 'intbl':
                    $this->inTable = true;
                    break;
                case 'pard':
                    if ($this->inTable && $this->cells === [] && $this->cell === [] && $this->runs === []) {
                        $this->inTable = false;
                    }
                    break;
                case 'par':
                    $this->paragraph($document);
                    break;
                case 'cell':
                    $this->inTable = true;
                    if ($this->runs !== [] || $this->cell === []) {
                        $this->paragraph($document);
                    }
                    $this->cells[] = ['type' => 'tableCell', 'content' => $this->cell];
                    $this->cell = [];
                    break;
                case 'row':
                    if ($this->cells !== []) {
                        $this->rows[] = ['type' => 'tableRow', 'content' => $this->cells];
                    }
                    $this->cells = [];
                    $this->inTable = false;
                    break;
                case 'emdash':
                case 'endash':
                case 'bullet':
                    $this->text(['emdash' => '—', 'endash' => '–', 'bullet' => '•'][$control], $state['marks']);
                    break;
            }
        }

        if ($groups !== []) {
            throw new InvalidImportDocument('Dokumen RTF terpotong.');
        }

        if ($this->runs !== []) {
            $this->paragraph($document);
        }

        $this->flushTable($document);

        return $document;
    }

    private function hexCharacter(string $source, int &$position, string $encoding): string
    {
        $hex = substr($source, $position, 2);
        $position += 2;

        $byte = strlen($hex) === 2 && ctype_xdigit($hex) ? hex2bin($hex) : false;

        return $byte === false ? '' : $this->decode($byte, $encoding);
    }

    private function decode(string $bytes, string $encoding): string
    {
        $text = mb_convert_encoding($bytes, 'UTF-8', $encoding);

        if ($text === false) {
            throw new InvalidImportDocument('Teks RTF tidak dapat diubah ke UTF-8.');
        }

        return $text;
    }

    /** @param array<string, bool> $marks */
    private function text(string $text, array $marks): void
    {
        if ($text !== '') {
            $active = array_map(fn (string $name): array => ['type' => $name], array_keys(array_filter($marks)));
            $last = array_key_last($this->runs);

            if ($last !== null && $this->runs[$last]['type'] === 'text' && ($this->runs[$last]['marks'] ?? []) === $active) {
                $this->runs[$last]['text'] .= $text;
            } else {
                $this->runs[] = ['type' => 'text', 'text' => $text, ...($active === [] ? [] : ['marks' => $active])];
            }
        }
    }

    private function paragraph(ExtractedDocument $document): void
    {
        $this->block(['type' => 'paragraph', 'content' => $this->runs], $document);
        $this->runs = [];
    }

    /** @param array<string, mixed> $block */
    private function block(array $block, ExtractedDocument $document): void
    {
        if ($this->inTable) {
            $this->cell[] = $block;

            return;
        }

        $this->flushTable($document);
        $document->add($block);
    }

    private function flushTable(ExtractedDocument $document): void
    {
        if ($this->rows !== []) {
            $document->add(['type' => 'table', 'content' => $this->rows]);
            $this->rows = [];
        }
    }
}
