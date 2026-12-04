<?php

namespace App\Actions\DocumentImport;

use App\Models\ImportBatch;
use App\Models\Question;
use App\Models\QuestionType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RunDocumentImport
{
    public function __construct(
        private ExtractDocument $extract,
        private ParseDocument $parser,
        private ImportStructureFallback $fallback,
        private ImportDrafts $drafts,
    ) {}

    public function handle(string $id, int $generation): void
    {
        $started = hrtime(true);
        $batch = DB::transaction(function () use ($id, $generation): ?ImportBatch {
            $record = ImportBatch::query()->lockForUpdate()->find($id);

            if ($record === null || $record->generation !== $generation || ! in_array($record->status, ['queued', 'processing'], true)) {
                return null;
            }

            $record->update(['status' => 'processing']);

            return $record;
        });

        if ($batch === null) {
            return;
        }

        $actor = User::query()->find($batch->uploaded_by);

        if ($actor === null || ! Gate::forUser($actor)->allows('create', [Question::class, $batch->organization])) {
            throw new InvalidImportDocument('Pengunggah sudah tidak memiliki izin impor.');
        }

        $disk = Storage::disk($batch->disk);
        $source = $disk->readStream($batch->file_path);

        if (! is_resource($source)) {
            throw new InvalidImportDocument('Dokumen sumber tidak ditemukan. Unggah kembali dokumen.');
        }

        $temporary = tmpfile();

        if ($temporary === false) {
            fclose($source);
            throw new \RuntimeException('Unable to open the import spool.');
        }

        $written = [];
        $published = false;

        try {
            $limit = (int) config('document-import.max_upload_mb') * 1024 * 1024;
            $copied = stream_copy_to_stream($source, $temporary, $limit + 1);

            if ($copied === false || $copied > $limit) {
                throw new InvalidImportDocument('Ukuran dokumen sumber melebihi batas unggah.');
            }

            $path = stream_get_meta_data($temporary)['uri'] ?? null;

            if (! is_string($path)) {
                throw new \RuntimeException('Unable to locate the import spool.');
            }

            $document = $this->extract->extractor($batch->file_type)->extract($path);
            $sections = $this->parser->sections($document->blocks);

            if ($sections === []) {
                throw new InvalidImportDocument('Dokumen tidak berisi teks, tabel, atau gambar yang dapat diproses.');
            }

            if ($batch->ai_allowed && array_filter($sections, fn (array $section): bool => $section['warnings'] !== []) !== []) {
                $suggested = $this->fallback->suggest($batch, $document->blocks, $this->parser);
                if ($suggested !== []) {
                    $sections = $suggested;
                } else {
                    $document->warn('Bantuan struktur AI tidak tersedia atau tidak meyakinkan. Periksa hasil parser.');
                }
            }

            $folder = "question-imports/{$batch->organization_id}/{$batch->id}/".Str::ulid();
            $assets = [];

            foreach ($document->images as $assetId => $image) {
                $path = "{$folder}/{$assetId}.{$image['extension']}";

                if (! $disk->put($path, $image['bytes'], ['visibility' => 'private'])) {
                    throw new \RuntimeException('Unable to store an import image.');
                }

                $written[] = $path;
                $assets[$assetId] = [
                    'path' => $path, 'mime' => $image['mime'], 'size' => $image['size'],
                    'checksum' => $image['checksum'], 'name' => $image['name'],
                ];
            }

            $batch->assets = $assets;
            $urls = $this->drafts->urls($batch);
            $candidates = [];
            $valid = 0;

            foreach ($sections as $offset => $section) {
                $candidate = $this->parser->candidate($section, $offset + 1);
                $errors = [];
                $payload = $candidate['parsed_payload'];

                if (in_array($candidate['answer_key_status'], ['missing', 'ambiguous'], true)) {
                    if ($payload['question_type'] === QuestionType::Matching->value) {
                        $errors['config.matching_pairs'] = 'Lengkapi atau koreksi pasangan jawaban sebelum konfirmasi.';
                    } else {
                        $errors['answers'] = 'Tetapkan kunci jawaban sebelum konfirmasi.';
                    }
                }

                try {
                    $payload = $this->drafts->payload($this->drafts->prepare($batch, $actor, $payload, $urls));
                } catch (ValidationException $exception) {
                    foreach ($exception->errors() as $field => $messages) {
                        $errors[$field] = $messages[0];
                    }
                }

                $valid += (int) ($errors === []);
                $candidates[] = [
                    ...$candidate, 'source_order' => $offset + 1, 'version' => 1,
                    'parsed_payload' => $this->drafts->replaceImages($payload, $urls),
                    'status' => $errors !== [] ? 'invalid' : ($candidate['warnings'] === [] ? 'parsed' : 'needs_review'),
                    'errors' => $errors,
                ];
            }

            $published = DB::transaction(function () use ($batch, $generation, $assets, $document, $candidates, $valid): bool {
                $record = ImportBatch::query()->lockForUpdate()->findOrFail($batch->id);

                if ($record->generation !== $generation || $record->status !== 'processing') {
                    return false;
                }

                $record->items()->createMany($candidates);
                $record->update([
                    'status' => 'preview_ready', 'assets' => $assets, 'warnings' => $document->warnings,
                    'total_questions' => count($candidates), 'parsed_questions' => $valid, 'failed_questions' => count($candidates) - $valid,
                ]);

                return true;
            }, attempts: 3);

            if ($published) {
                Log::info('document_import.completed', [
                    'batch_id' => $id, 'organization_id' => $batch->organization_id, 'user_id' => $actor->id,
                    'status' => 'preview_ready', 'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
                    'items' => count($candidates), 'valid_items' => $valid, 'source_bytes' => $copied,
                ]);
            }
        } finally {
            fclose($source);
            fclose($temporary);

            if (! $published && $written !== []) {
                $disk->delete($written);
            }
        }
    }
}
