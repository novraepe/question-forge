<?php

namespace App\Actions\DocumentImport;

use Illuminate\Support\Str;

class ExtractedDocument
{
    /** @var list<array<string, mixed>> */
    public array $blocks = [];

    /** @var array<string, array{bytes: string, mime: string, extension: string, size: int, checksum: string, name: string}> */
    public array $images = [];

    /** @var list<string> */
    public array $warnings = [];

    private int $imageBytes = 0;

    /** @param array<string, mixed> $block */
    public function add(array $block): void
    {
        if (count($this->blocks) >= 10_000) {
            throw new InvalidImportDocument('Dokumen terlalu panjang. Bagi menjadi beberapa dokumen.');
        }

        $this->blocks[] = $block;
    }

    /** @return array<string, mixed>|null */
    public function image(string $bytes, string $label): ?array
    {
        $size = strlen($bytes);
        $info = $size <= 5 * 1024 * 1024 ? @getimagesizefromstring($bytes) : false;
        $formats = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];

        if ($info === false || ! isset($formats[$info[2]]) || max($info[0], $info[1]) > 4096) {
            $this->warn('Sebagian gambar tidak didukung atau melebihi batas ukuran dan dimensi.');

            return null;
        }

        $checksum = hash('sha256', $bytes);

        foreach ($this->images as $id => $image) {
            if ($image['checksum'] === $checksum) {
                return $this->imageNode($id, $label);
            }
        }

        if (count($this->images) >= 50 || $this->imageBytes + $size > 25 * 1024 * 1024) {
            throw new InvalidImportDocument('Jumlah atau total ukuran gambar terlalu besar. Bagi dokumen menjadi beberapa bagian.');
        }

        $this->imageBytes += $size;
        $id = Str::lower((string) Str::ulid());
        $extension = $formats[$info[2]];
        $this->images[$id] = [
            'bytes' => $bytes, 'mime' => image_type_to_mime_type($info[2]), 'extension' => $extension,
            'size' => $size, 'checksum' => $checksum, 'name' => "gambar.{$extension}",
        ];

        return $this->imageNode($id, $label);
    }

    public function warn(string $message): void
    {
        if (! in_array($message, $this->warnings, true)) {
            $this->warnings[] = $message;
        }
    }

    /** @return array{type: 'image', attrs: array{mediaId: string, alt: string}} */
    private function imageNode(string $id, string $label): array
    {
        return ['type' => 'image', 'attrs' => ['mediaId' => $id, 'alt' => mb_substr($label, 0, 255)]];
    }
}
