<?php

namespace App\Actions\MoodleExport;

use DOMDocument;
use DOMElement;
use DOMXPath;

class ValidateMoodleXml
{
    /** @param list<array{type: string, name: string, category: string, fractions: list<string>, settings: array<string, string>, pairs: list<array{left: string, right: string}>}> $expected */
    public function handle(string $path, array $expected): void
    {
        $document = new DOMDocument;
        if (! @$document->load($path, LIBXML_NONET) || $document->doctype !== null || $document->documentElement?->tagName !== 'quiz'
            || strtoupper((string) $document->encoding) !== 'UTF-8') {
            $this->invalid();
        }

        $xpath = new DOMXPath($document);
        $category = null;
        $index = 0;

        foreach ($xpath->query('/quiz/*') ?: [] as $node) {
            if (! $node instanceof DOMElement || $node->tagName !== 'question') {
                $this->invalid();
            }

            $type = $node->getAttribute('type');
            if ($type === 'category') {
                $category = $xpath->evaluate('string(category/text)', $node);

                continue;
            }

            $reference = $expected[$index++] ?? null;

            if ($reference === null || $type !== $reference['type'] || $category !== $reference['category']
                || $xpath->evaluate('string(name/text)', $node) !== $reference['name']
                || $xpath->evaluate('count(questiontext/text | generalfeedback/text | defaultgrade | penalty)', $node) !== 4.0
                || trim((string) $xpath->evaluate('string(questiontext/text)', $node)) === '') {
                $this->invalid();
            }

            $fractions = [];
            foreach ($xpath->query('./answer', $node) ?: [] as $answer) {
                if (! $answer instanceof DOMElement || $xpath->evaluate('count(text | feedback/text)', $answer) !== 2.0) {
                    $this->invalid();
                }
                $fractions[] = $answer->getAttribute('fraction');
            }

            if ($fractions !== $reference['fractions']) {
                $this->invalid();
            }

            $pairs = [];
            foreach ($xpath->query('./subquestion', $node) ?: [] as $pair) {
                if (! $pair instanceof DOMElement || $pair->getAttribute('format') !== 'plain_text'
                    || $xpath->evaluate('count(*)', $pair) !== 2.0
                    || $xpath->evaluate('count(text)', $pair) !== 1.0
                    || $xpath->evaluate('count(answer)', $pair) !== 1.0
                    || $xpath->evaluate('count(answer/text)', $pair) !== 1.0
                    || $xpath->evaluate('count(answer/*)', $pair) !== 1.0) {
                    $this->invalid();
                }
                $pairs[] = [
                    'left' => $xpath->evaluate('string(text)', $pair),
                    'right' => $xpath->evaluate('string(answer/text)', $pair),
                ];
            }
            if ($pairs !== $reference['pairs']) {
                $this->invalid();
            }

            foreach ($reference['settings'] as $tag => $value) {
                if ($xpath->evaluate('count('.$tag.')', $node) !== 1.0 || $xpath->evaluate('string('.$tag.')', $node) !== $value) {
                    $this->invalid();
                }
            }

            foreach ($xpath->query('./questiontext | ./generalfeedback | ./answer | ./answer/feedback', $node) ?: [] as $field) {
                if (! $field instanceof DOMElement) {
                    $this->invalid();
                }

                $this->files($xpath, $field);
            }
        }

        if ($index !== count($expected)) {
            $this->invalid();
        }
    }

    private function files(DOMXPath $xpath, DOMElement $field): void
    {
        $files = [];

        foreach ($xpath->query('./file', $field) ?: [] as $file) {
            if (! $file instanceof DOMElement || $file->getAttribute('path') !== '/' || $file->getAttribute('encoding') !== 'base64'
                || preg_match('/^qf-[0-9a-z]{26}\.(png|jpg|gif|webp)$/D', $file->getAttribute('name')) !== 1
                || base64_decode($file->textContent, true) === false || isset($files[$file->getAttribute('name')])) {
                $this->invalid();
            }

            $files[$file->getAttribute('name')] = true;
        }

        if ($field->getAttribute('format') !== 'html') {
            if ($files !== []) {
                $this->invalid();
            }

            return;
        }

        $html = (string) $xpath->evaluate('string(text)', $field);
        preg_match_all('/<img src="([^"]+)"/', $html, $references);
        $targets = [];

        foreach ($references[1] as $url) {
            if (! str_starts_with($url, '@@PLUGINFILE@@/') || ! isset($files[basename($url)])) {
                $this->invalid();
            }

            $targets[basename($url)] = true;
        }

        if (array_diff_key($files, $targets) !== []) {
            $this->invalid();
        }
    }

    private function invalid(): never
    {
        throw new ExportValidationFailure([ExportValidationFailure::issue('xml', 'XML yang dihasilkan gagal diverifikasi. Buat ekspor baru.')]);
    }
}
