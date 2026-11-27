<?php

namespace App\Actions\QuestionEditor;

use App\Models\Organization;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RenderRichText
{
    private const array Blocks = [
        'paragraph', 'heading', 'blockquote', 'bulletList', 'orderedList',
        'codeBlock', 'horizontalRule', 'table', 'image',
    ];

    private const array Children = [
        'doc' => self::Blocks,
        'paragraph' => ['text', 'hardBreak'],
        'heading' => ['text', 'hardBreak'],
        'blockquote' => self::Blocks,
        'bulletList' => ['listItem'],
        'orderedList' => ['listItem'],
        'listItem' => self::Blocks,
        'codeBlock' => ['text'],
        'table' => ['tableRow'],
        'tableRow' => ['tableCell', 'tableHeader'],
        'tableCell' => self::Blocks,
        'tableHeader' => self::Blocks,
    ];

    private const array Tags = [
        'paragraph' => 'p', 'blockquote' => 'blockquote', 'bulletList' => 'ul',
        'orderedList' => 'ol', 'listItem' => 'li', 'table' => 'table',
        'tableRow' => 'tr', 'tableCell' => 'td', 'tableHeader' => 'th',
    ];

    private const array Marks = ['bold' => 'strong', 'italic' => 'em', 'underline' => 'u', 'strike' => 's', 'code' => 'code'];

    /**
     * @param  array<mixed>  $document
     * @param  array<string, string>  $stagedUrls
     * @return array{json: array<string, mixed>, html: string, mediaIds: list<string>, hasContent: bool}
     */
    public function handle(array $document, Organization $organization, string $field, array $stagedUrls = []): array
    {
        $metrics = ['nodes' => 0, 'length' => 0, 'media' => [], 'hasContent' => false, 'urls' => $stagedUrls];
        [$json, $html] = $this->render($document, 'root', $organization, $field, $metrics, 0);

        return [
            'json' => $json,
            'html' => $html,
            'mediaIds' => array_values(array_unique($metrics['media'])),
            'hasContent' => $metrics['hasContent'],
        ];
    }

    /**
     * @param  array<mixed>  $node
     * @param  array{nodes: int, length: int, media: list<string>, hasContent: bool, urls: array<string, string>}  $metrics
     * @return array{array<string, mixed>, string}
     */
    private function render(array $node, string $parent, Organization $organization, string $field, array &$metrics, int $depth): array
    {
        $type = $node['type'] ?? null;
        $allowed = $parent === 'root' ? ['doc'] : (self::Children[$parent] ?? []);
        $children = $node['content'] ?? [];
        $attrs = $node['attrs'] ?? [];

        if (++$metrics['nodes'] > 500 || $depth > 20 || ! in_array($type, $allowed, true)
            || ! is_array($children) || ! array_is_list($children) || ! is_array($attrs)) {
            $this->invalid($field);
        }

        if ($type === 'text') {
            $text = $node['text'] ?? null;
            $marks = $node['marks'] ?? [];

            if (! is_string($text) || $text === '' || ! is_array($marks) || ! array_is_list($marks)
                || ($parent === 'codeBlock' && $marks !== [])
                || ($metrics['length'] += mb_strlen($text)) > 30_000) {
                $this->invalid($field);
            }

            $metrics['hasContent'] = $metrics['hasContent'] || trim($text) !== '';

            return $this->renderText($text, $marks, $field);
        }

        if ($type === 'image') {
            $id = $attrs['mediaId'] ?? null;

            if (! is_string($id) || ! Str::isUlid($id)) {
                $this->invalid($field, 'Gunakan gambar yang diunggah melalui editor.');
            }

            $id = Str::lower($id);
            $alt = is_string($attrs['alt'] ?? null) ? mb_substr($attrs['alt'], 0, 255) : '';
            $url = $metrics['urls'][$id] ?? route('organizations.question-media.show', [$organization, $id], absolute: false);
            $metrics['media'][] = $id;
            $metrics['hasContent'] = true;

            return [
                ['type' => 'image', 'attrs' => ['mediaId' => $id, 'src' => $url, 'alt' => $alt]],
                '<img src="'.e($url).'" alt="'.e($alt).'">',
            ];
        }

        if ($type === 'hardBreak' || $type === 'horizontalRule') {
            return [['type' => $type], $type === 'hardBreak' ? '<br>' : '<hr>'];
        }

        if (($children === [] && ! in_array($type, ['paragraph', 'heading', 'codeBlock'], true))
            || ($type === 'listItem' && data_get($children, '0.type') !== 'paragraph')) {
            $this->invalid($field);
        }

        $json = ['type' => $type];
        $html = '';

        foreach ($children as $child) {
            if (! is_array($child)) {
                $this->invalid($field);
            }

            [$clean, $markup] = $this->render($child, $type, $organization, $field, $metrics, $depth + 1);
            $json['content'][] = $clean;
            $html .= $markup;
        }

        if ($type === 'doc') {
            return [$json, $html];
        }

        if ($type === 'codeBlock') {
            return [$json, '<pre><code>'.$html.'</code></pre>'];
        }

        $tag = self::Tags[$type] ?? 'p';
        $attributes = '';

        if ($type === 'heading') {
            $level = $this->integerAttribute($attrs, 'level', 1, 6, $field);
            $json['attrs']['level'] = $level;
            $tag = 'h'.$level;
        }

        if ($type === 'orderedList') {
            $start = $this->integerAttribute($attrs, 'start', 1, 9999, $field);
            $json['attrs']['start'] = $start;
            $attributes = ' start="'.$start.'"';
        }

        if ($type === 'tableCell' || $type === 'tableHeader') {
            foreach (['colspan', 'rowspan'] as $name) {
                $span = $this->integerAttribute($attrs, $name, 1, 20, $field);
                $json['attrs'][$name] = $span;
                $attributes .= ' '.$name.'="'.$span.'"';
            }
        }

        return [$json, '<'.$tag.$attributes.'>'.$html.'</'.$tag.'>'];
    }

    /**
     * @param  list<mixed>  $marks
     * @return array{array<string, mixed>, string}
     */
    private function renderText(string $text, array $marks, string $field): array
    {
        $clean = [];
        $html = e($text);

        foreach ($marks as $mark) {
            $type = is_array($mark) ? ($mark['type'] ?? null) : null;

            if (! is_string($type) || isset($clean[$type])) {
                $this->invalid($field);
            }

            if ($type === 'link') {
                $href = data_get($mark, 'attrs.href');

                if (! is_string($href) || strlen($href) > 2048 || ! filter_var($href, FILTER_VALIDATE_URL)
                    || ! in_array(strtolower((string) parse_url($href, PHP_URL_SCHEME)), ['http', 'https'], true)) {
                    $this->invalid($field, 'Tautan hanya boleh menggunakan URL HTTP atau HTTPS.');
                }

                $clean[$type] = ['type' => $type, 'attrs' => ['href' => $href]];
                $html = '<a href="'.e($href).'" rel="noopener noreferrer">'.$html.'</a>';

                continue;
            }

            $tag = self::Marks[$type] ?? $this->invalid($field);
            $clean[$type] = ['type' => $type];
            $html = '<'.$tag.'>'.$html.'</'.$tag.'>';
        }

        $json = ['type' => 'text', 'text' => $text];

        if ($clean !== []) {
            $json['marks'] = array_values($clean);
        }

        return [$json, $html];
    }

    /** @param array<mixed> $attrs */
    private function integerAttribute(array $attrs, string $name, int $default, int $max, string $field): int
    {
        $value = $attrs[$name] ?? $default;

        if (! is_int($value) || $value < 1 || $value > $max) {
            $this->invalid($field);
        }

        return $value;
    }

    private function invalid(string $field, string $message = 'Format konten soal tidak didukung.'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
