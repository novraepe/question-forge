<?php

namespace App\Actions\DocumentImport;

class ExtractDocument
{
    public function extractor(string $format): DocumentExtractor
    {
        return match ($format) {
            'docx' => new DocxExtractor,
            'rtf' => new RtfExtractor,
            default => throw new InvalidImportDocument('Gunakan dokumen RTF atau DOCX.'),
        };
    }
}
