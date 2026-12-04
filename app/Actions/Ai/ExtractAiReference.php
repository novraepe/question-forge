<?php

namespace App\Actions\Ai;

use App\Actions\DocumentImport\DocxExtractor;
use App\Actions\DocumentImport\InvalidImportDocument;
use App\Actions\DocumentImport\ParseDocument;
use Illuminate\Http\UploadedFile;
use Symfony\Component\Process\Exception\RuntimeException;
use Symfony\Component\Process\Process;

class ExtractAiReference
{
    public const int MaxUploadMb = 5;

    private const int PreviewCharacters = 40_000;

    private const int PdfOutputBytes = 512_000;

    public function __construct(private ParseDocument $parser, private AiPrompt $prompt, private DocxExtractor $docx) {}

    /** @return array{text: string, truncated: bool, warnings: list<string>} */
    public function preview(UploadedFile $file): array
    {
        $format = strtolower($file->getClientOriginalExtension());
        $warnings = [];
        $limited = false;

        if ($format === 'pdf' && $file->getMimeType() === 'application/pdf') {
            [$text, $limited] = $this->pdf($file->getPathname());
        } elseif ($format === 'docx' && in_array($file->getMimeType(), [
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip',
            'application/x-zip-compressed', 'application/octet-stream',
        ], true)) {
            $document = $this->docx->extract($file->getPathname(), includeImages: false);
            $text = implode("\n", array_map($this->parser->plain(...), $document->blocks));
            $warnings = $document->warnings;
        } else {
            throw new InvalidImportDocument('Isi berkas tidak sesuai dengan format DOCX atau PDF.');
        }

        $text = $this->prompt->redact(mb_scrub(str_replace("\f", "\n", $text), 'UTF-8'));
        if (preg_match('/[\p{L}\p{N}\p{S}]/u', $text) !== 1) {
            throw new InvalidImportDocument($format === 'pdf'
                ? 'PDF tidak berisi teks yang dapat dibaca. Unggah PDF yang teksnya bisa disalin atau versi DOCX.'
                : 'DOCX tidak berisi teks yang dapat digunakan sebagai referensi.');
        }

        return [
            'text' => mb_substr($text, 0, self::PreviewCharacters),
            'truncated' => $limited || mb_strlen($text) > self::PreviewCharacters,
            'warnings' => $warnings,
        ];
    }

    /** @return array{string, bool} */
    private function pdf(string $path): array
    {
        $binary = config('ai-assistant.reference_pdftotext');
        if (! is_string($binary) || ! is_file($binary) || ! is_executable($binary)) {
            throw new InvalidImportDocument('Pembaca PDF belum tersedia pada server. Gunakan DOCX atau hubungi administrator.');
        }

        $process = new Process([$binary, '-enc', 'UTF-8', $path, '-']);
        $process->setTimeout(10);
        $text = '';
        $errors = '';

        try {
            $process->run(function (string $channel, string $chunk) use ($process, &$text, &$errors): void {
                if ($channel === Process::OUT) {
                    $text .= substr($chunk, 0, max(0, self::PdfOutputBytes + 1 - strlen($text)));
                    $process->clearOutput();
                } else {
                    $errors .= substr($chunk, 0, max(0, 1024 - strlen($errors)));
                    $process->clearErrorOutput();
                }
            });
        } catch (RuntimeException) {
            throw new InvalidImportDocument('PDF tidak selesai dibaca. Coba unggah PDF yang lebih kecil.');
        }

        if (! $process->isSuccessful()) {
            throw new InvalidImportDocument(str_contains(strtolower($errors), 'password')
                ? 'PDF terlindungi sandi. Unggah salinan tanpa sandi.'
                : 'PDF tidak dapat dibaca. Pastikan berkas bisa dibuka dan unggah kembali.');
        }

        return [$text, strlen($text) > self::PdfOutputBytes];
    }
}
