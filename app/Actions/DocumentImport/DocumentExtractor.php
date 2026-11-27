<?php

namespace App\Actions\DocumentImport;

interface DocumentExtractor
{
    public function inspect(string $path): void;

    public function extract(string $path): ExtractedDocument;
}
