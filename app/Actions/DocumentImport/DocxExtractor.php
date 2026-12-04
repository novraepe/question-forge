<?php

namespace App\Actions\DocumentImport;

use DOMDocument;
use DOMElement;
use ZipArchive;

class DocxExtractor implements DocumentExtractor
{
    public function inspect(string $path): void
    {
        $zip = $this->open($path);
        $zip->close();
    }

    public function extract(string $path, bool $includeImages = true): ExtractedDocument
    {
        $zip = $this->open($path);

        try {
            $word = $this->xml($this->entry($zip, 'word/document.xml', 8 * 1024 * 1024));
            $relations = [];
            $relationships = $zip->getFromName('word/_rels/document.xml.rels', 1024 * 1024 + 1);

            if ($relationships !== false) {
                if (strlen($relationships) > 1024 * 1024) {
                    throw new InvalidImportDocument('Relasi DOCX terlalu besar.');
                }

                foreach ($this->children($this->xml($relationships)->documentElement, 'Relationship') as $relation) {
                    $relations[$relation->getAttribute('Id')] = [
                        'target' => $relation->getAttribute('Target'),
                        'external' => $relation->getAttribute('TargetMode') === 'External',
                    ];
                }
            }

            $document = new ExtractedDocument;
            $body = $this->children($word->documentElement, 'body')[0] ?? null;

            foreach ($this->children($body) as $block) {
                if ($block->localName === 'p') {
                    foreach ($this->paragraph($block, $zip, $relations, $document, $includeImages) as $node) {
                        $document->add($node);
                    }
                } elseif ($block->localName === 'tbl') {
                    $table = $this->table($block, $zip, $relations, $document, $includeImages);

                    if ($table !== null) {
                        $document->add($table);
                    }
                } elseif ($block->localName !== 'sectPr') {
                    $document->warn('Ada elemen DOCX di luar paragraf dan tabel yang tidak dapat diimpor.');
                }
            }

            return $document;
        } finally {
            $zip->close();
        }
    }

    private function open(string $path): ZipArchive
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            throw new InvalidImportDocument('Berkas bukan arsip DOCX yang valid.');
        }

        try {
            if ($zip->numFiles > 1500) {
                throw new InvalidImportDocument('Paket DOCX memiliki terlalu banyak entri.');
            }

            $total = 0;

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $entry = $zip->statIndex($index);

                if ($entry === false || str_contains($entry['name'], '\\')
                    || preg_match('~(?:^/|(?:^|/)[.]{1,2}(?:/|$)|^[a-z]:)~i', $entry['name']) === 1
                    || str_contains($entry['name'], "\0") || $entry['encryption_method'] !== ZipArchive::EM_NONE) {
                    throw new InvalidImportDocument('Paket DOCX memiliki entri arsip yang tidak dapat diproses.');
                }

                if (preg_match('~(?:vbaProject\.bin|/embeddings/|/activeX/)~i', $entry['name']) === 1) {
                    throw new InvalidImportDocument('DOCX berisi makro atau objek tertanam yang tidak didukung.');
                }

                $total += $entry['size'];

                if ($total > 64 * 1024 * 1024 || $entry['size'] > 25 * 1024 * 1024) {
                    throw new InvalidImportDocument('Ukuran hasil dekompresi DOCX melebihi batas.');
                }
            }

            $types = $this->xml($this->entry($zip, '[Content_Types].xml', 512 * 1024));
            $main = false;

            foreach ($this->children($types->documentElement, 'Override') as $part) {
                if ($part->getAttribute('PartName') === '/word/document.xml') {
                    $main = $part->getAttribute('ContentType') === 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml';
                }
            }

            if (! $main || $zip->locateName('word/document.xml') === false) {
                throw new InvalidImportDocument('Paket tidak berisi dokumen Word DOCX tanpa makro.');
            }
        } catch (\Throwable $error) {
            $zip->close();

            throw $error;
        }

        return $zip;
    }

    private function entry(ZipArchive $zip, string $name, int $limit): string
    {
        $contents = $zip->getFromName($name, $limit + 1);

        if ($contents === false || strlen($contents) > $limit) {
            throw new InvalidImportDocument('Komponen DOCX hilang atau terlalu besar.');
        }

        return $contents;
    }

    private function xml(string $source): DOMDocument
    {
        $tree = new DOMDocument;

        if ($source === '' || preg_match('/<!\s*(?:DOCTYPE|ENTITY)\b/i', $source) === 1
            || ! @$tree->loadXML($source, LIBXML_NONET) || $tree->doctype !== null) {
            throw new InvalidImportDocument('Struktur XML pada DOCX tidak didukung.');
        }

        return $tree;
    }

    /** @return list<DOMElement> */
    private function children(?DOMElement $node, ?string $name = null): array
    {
        if ($node === null) {
            return [];
        }

        $result = [];

        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement && ($name === null || $child->localName === $name)) {
                $result[] = $child;
            }
        }

        return $result;
    }

    /**
     * @param  array<string, array{target: string, external: bool}>  $relations
     * @return list<array<string, mixed>>
     */
    private function paragraph(DOMElement $element, ZipArchive $zip, array $relations, ExtractedDocument $document, bool $includeImages): array
    {
        $nodes = [];
        $runs = [];

        foreach ($this->children($element) as $child) {
            if ($child->localName === 'r') {
                $runs[] = $child;
            } elseif ($child->localName === 'hyperlink') {
                array_push($runs, ...$this->children($child, 'r'));
            } elseif (in_array($child->localName, ['oMath', 'oMathPara', 'sdt', 'ins', 'del', 'fldSimple', 'AlternateContent'], true)) {
                $document->warn('Ada rumus, revisi, atau kontrol konten DOCX yang tidak dapat diimpor.');
            }
        }

        $formatted = [];
        $style = $this->children($this->children($element, 'pPr')[0] ?? null, 'pStyle')[0] ?? null;
        $heading = $style !== null && preg_match('/^heading([1-6])$/i', $this->wordAttr($style, 'val'), $match) === 1 ? (int) $match[1] : null;

        foreach ($runs as $run) {
            $marks = [];

            foreach ($this->children($this->children($run, 'rPr')[0] ?? null) as $property) {
                $type = ['b' => 'bold', 'i' => 'italic', 'u' => 'underline', 'strike' => 'strike'][$property->localName] ?? null;

                if ($type !== null && ! in_array(strtolower($this->wordAttr($property, 'val')), ['0', 'false', 'off', 'none'], true)) {
                    $marks[] = ['type' => $type];
                }
            }

            $parent = $run->parentNode;
            $link = $parent instanceof DOMElement && $parent->localName === 'hyperlink'
                ? ($relations[$this->relationshipAttr($parent, 'id')]['target'] ?? '') : '';

            if (preg_match('~^https?://~i', $link) && filter_var($link, FILTER_VALIDATE_URL)) {
                $marks[] = ['type' => 'link', 'attrs' => ['href' => $link]];
            }

            foreach ($this->children($run) as $piece) {
                if ($piece->localName === 't' || $piece->localName === 'tab') {
                    $text = $piece->localName === 'tab' ? "\t" : $piece->textContent;

                    if ($text !== '') {
                        $formatted[] = ['type' => 'text', 'text' => $text, ...($marks === [] ? [] : ['marks' => $marks])];
                    }
                } elseif (in_array($piece->localName, ['br', 'cr'], true)) {
                    $formatted[] = ['type' => 'hardBreak'];
                } elseif (in_array($piece->localName, ['drawing', 'pict'], true)) {
                    if (! $includeImages) {
                        $document->warn('Gambar DOCX dilewati saat mengambil teks referensi.');

                        continue;
                    }

                    $blip = $piece->getElementsByTagNameNS('*', 'blip')->item(0);
                    $target = $blip instanceof DOMElement ? ($relations[$this->relationshipAttr($blip, 'embed')] ?? null) : null;

                    if ($target === null || $target['external'] || ! str_starts_with($target['target'], 'media/')) {
                        $document->warn('Gambar tertaut atau objek gambar DOCX yang tidak didukung dilewati.');

                        continue;
                    }

                    $bytes = $zip->getFromName('word/'.$target['target'], 5 * 1024 * 1024 + 1);

                    if ($bytes === false) {
                        $document->warn('Ada gambar DOCX yang tidak ditemukan.');

                        continue;
                    }

                    $image = $document->image($bytes, basename($target['target']));

                    if ($image !== null) {
                        if ($formatted !== []) {
                            $nodes[] = $this->textBlock($formatted, $heading);
                            $formatted = [];
                        }

                        $nodes[] = $image;
                    }
                } elseif (in_array($piece->localName, ['footnoteReference', 'endnoteReference', 'object', 'sym'], true)) {
                    $document->warn('Ada catatan kaki, simbol, atau objek DOCX yang tidak dapat diimpor.');
                }
            }
        }

        if ($formatted !== [] || $nodes === []) {
            $nodes[] = $this->textBlock($formatted, $heading);
        }

        return $nodes;
    }

    /**
     * @param  list<array<string, mixed>>  $content
     * @return array<string, mixed>
     */
    private function textBlock(array $content, ?int $heading): array
    {
        return ['type' => $heading === null ? 'paragraph' : 'heading', 'content' => $content,
            ...($heading === null ? [] : ['attrs' => ['level' => $heading]])];
    }

    /**
     * @param  array<string, array{target: string, external: bool}>  $relations
     * @return array<string, mixed>|null
     */
    private function table(DOMElement $element, ZipArchive $zip, array $relations, ExtractedDocument $document, bool $includeImages): ?array
    {
        $rows = [];

        foreach ($this->children($element, 'tr') as $row) {
            $cells = [];
            $header = $this->children($this->children($row, 'trPr')[0] ?? null, 'tblHeader') !== [];

            foreach ($this->children($row, 'tc') as $cell) {
                $content = [];
                $span = $this->children($this->children($cell, 'tcPr')[0] ?? null, 'gridSpan')[0] ?? null;

                if ($this->children($cell, 'tbl') !== []) {
                    $document->warn('Tabel bersarang pada DOCX memerlukan koreksi manual.');
                }

                foreach ($this->children($cell, 'p') as $paragraph) {
                    array_push($content, ...$this->paragraph($paragraph, $zip, $relations, $document, $includeImages));
                }

                $cells[] = [
                    'type' => $header ? 'tableHeader' : 'tableCell',
                    'attrs' => ['colspan' => $span === null ? 1 : max(1, (int) $this->wordAttr($span, 'val'))],
                    'content' => $content === [] ? [['type' => 'paragraph']] : $content,
                ];
            }

            if ($cells !== []) {
                $rows[] = ['type' => 'tableRow', 'content' => $cells];
            }
        }

        return $rows === [] ? null : ['type' => 'table', 'content' => $rows];
    }

    private function wordAttr(DOMElement $node, string $name): string
    {
        return $node->getAttributeNS($node->namespaceURI, $name);
    }

    private function relationshipAttr(DOMElement $node, string $name): string
    {
        return $node->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', $name)
            ?: $node->getAttributeNS('http://purl.oclc.org/ooxml/officeDocument/relationships', $name);
    }
}
