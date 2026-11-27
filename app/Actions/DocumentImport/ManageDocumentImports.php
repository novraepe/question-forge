<?php

namespace App\Actions\DocumentImport;

use App\Actions\QuestionEditor\SaveQuestion;
use App\Jobs\ProcessDocumentImport;
use App\Models\ImportBatch;
use App\Models\ImportItem;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ManageDocumentImports
{
    public function __construct(private ImportDrafts $drafts, private SaveQuestion $questions) {}

    public function start(Organization $organization, User $actor, UploadedFile $file, bool $allowAi): ImportBatch
    {
        $diskName = (string) config('document-import.disk');
        $disk = Storage::disk($diskName);
        $format = strtolower($file->getClientOriginalExtension());
        $name = mb_substr(basename(str_replace('\\', '/', $file->getClientOriginalName())), 0, 255);
        $path = $disk->putFileAs('question-imports/'.$organization->id.'/sources', $file, Str::ulid().'.'.$format, ['visibility' => 'private']);

        if ($path === false) {
            throw ValidationException::withMessages(['document' => 'Dokumen gagal disimpan. Coba lagi.']);
        }

        try {
            $batch = $organization->imports()->create([
                'uploaded_by' => $actor->id, 'disk' => $diskName, 'file_path' => $path, 'original_filename' => $name,
                'file_type' => $format, 'status' => 'queued', 'generation' => 1,
                'ai_allowed' => $allowAi && $organization->allowsImportAi(),
                'parser_version' => ParseDocument::Version, 'template_version' => '1',
            ]);
        } catch (Throwable $error) {
            $disk->delete($path);

            throw $error;
        }

        $this->dispatch($batch);

        return $batch;
    }

    public function retry(Organization $organization, ImportBatch $batch, User $actor): void
    {
        $queued = DB::transaction(function () use ($organization, $batch, $actor): ImportBatch {
            $locked = $this->lock($organization, $batch, $actor);

            if ($locked->status !== 'failed') {
                throw ValidationException::withMessages(['import' => 'Hanya impor yang gagal dapat dicoba ulang.']);
            }

            $locked->update(['status' => 'queued', 'generation' => $locked->generation + 1, 'error_summary' => null]);

            return $locked;
        }, attempts: 3);

        $this->dispatch($queued);
    }

    public function cancel(Organization $organization, ImportBatch $batch, User $actor): void
    {
        DB::transaction(function () use ($organization, $batch, $actor): void {
            $locked = $this->lock($organization, $batch, $actor);

            if (! in_array($locked->status, ['queued', 'processing'], true)) {
                throw ValidationException::withMessages(['import' => 'Impor ini sudah melewati tahap pembatalan.']);
            }

            $locked->update(['status' => 'cancelled']);
        }, attempts: 3);
    }

    /** @param array<string, mixed> $input */
    public function correct(Organization $organization, ImportBatch $batch, ImportItem $item, User $actor, array $input): void
    {
        DB::transaction(function () use ($organization, $batch, $item, $actor, $input): void {
            $locked = $this->lock($organization, $batch, $actor);
            $record = $locked->items()->findOrFail($item->id);
            $this->requireEditable($locked, $record);
            $this->requireVersion($record, (int) $input['version']);
            $fixed = $this->drafts->payload($this->drafts->prepare($locked, $actor, $input));

            $record->update([
                'parsed_payload' => $fixed, 'status' => 'parsed', 'errors' => [], 'version' => $record->version + 1,
                'answer_key_status' => $fixed['question_type'] === 'essay' ? 'not_applicable' : 'found',
            ]);
            $this->updateProgress($locked);
        }, attempts: 3);
    }

    public function reject(Organization $organization, ImportBatch $batch, ImportItem $item, User $actor, int $version): void
    {
        DB::transaction(function () use ($organization, $batch, $item, $actor, $version): void {
            $locked = $this->lock($organization, $batch, $actor);
            $record = $locked->items()->findOrFail($item->id);
            $this->requireEditable($locked, $record);
            $this->requireVersion($record, $version);
            $record->update(['status' => 'rejected', 'version' => $record->version + 1]);
            $this->updateProgress($locked);
        }, attempts: 3);
    }

    /** @param array<string, int> $versions */
    public function confirm(Organization $organization, ImportBatch $batch, User $actor, array $versions): int
    {
        return DB::transaction(function () use ($organization, $batch, $actor, $versions): int {
            $locked = $this->lock($organization, $batch, $actor);
            $items = $locked->items()->whereKey(array_keys($versions))->orderBy('source_order')->get();
            abort_unless($items->count() === count($versions), 404);
            $count = 0;

            foreach ($items as $item) {
                if ($item->status === 'confirmed') {
                    continue;
                }

                $this->requireEditable($locked, $item);
                $this->requireVersion($item, $versions[$item->id]);

                if ($item->errors !== [] || in_array($item->answer_key_status, ['missing', 'ambiguous'], true)) {
                    throw ValidationException::withMessages(['items' => 'Periksa dan koreksi soal nomor '.$item->source_order.' sebelum konfirmasi.']);
                }

                try {
                    $payload = $this->drafts->materialize($locked, $actor, $item->parsed_payload);
                    $question = $this->questions->handle($locked->organization, $actor, $payload);
                } catch (ValidationException $exception) {
                    throw ValidationException::withMessages(['items' => 'Soal '.$item->source_order.' tidak dapat dikonfirmasi. '.$exception->validator->errors()->first()]);
                }

                $item->update(['question_id' => $question->id, 'status' => 'confirmed', 'version' => $item->version + 1]);
                $count++;
            }

            if ($count > 0) {
                $this->updateProgress($locked);
            }

            return $count;
        }, attempts: 3);
    }

    public function requireEditable(ImportBatch $batch, ImportItem $item): void
    {
        if ($batch->status !== 'preview_ready' || in_array($item->status, ['confirmed', 'rejected'], true)) {
            throw ValidationException::withMessages(['items' => 'Item ini sudah diproses atau batch belum siap.']);
        }
    }

    private function requireVersion(ImportItem $item, int $version): void
    {
        if ($item->version !== $version) {
            throw ValidationException::withMessages(['version' => 'Item sudah berubah. Muat ulang sebelum melanjutkan.']);
        }
    }

    private function lock(Organization $organization, ImportBatch $batch, User $actor): ImportBatch
    {
        $scope = Organization::query()->lockForUpdate()->findOrFail($organization->id);
        $locked = $scope->imports()->lockForUpdate()->findOrFail($batch->id);
        $locked->setRelation('organization', $scope);
        Gate::forUser($actor)->authorize('view', $locked);

        return $locked;
    }

    private function updateProgress(ImportBatch $batch): void
    {
        $invalid = $batch->items()->where('status', 'invalid')->count();
        $rejected = $batch->items()->where('status', 'rejected')->count();
        $pending = $batch->items()->whereNotIn('status', ['confirmed', 'rejected'])->exists();
        $warnings = $rejected > 0 || ($batch->warnings ?? []) !== [] || $batch->items()->whereJsonLength('warnings', '>', 0)->exists();

        $batch->update([
            'status' => $pending ? 'preview_ready' : ($warnings ? 'completed_with_warnings' : 'completed'),
            'parsed_questions' => $batch->total_questions - $invalid - $rejected,
            'failed_questions' => $invalid,
        ]);
    }

    private function dispatch(ImportBatch $batch): void
    {
        try {
            Bus::dispatch(new ProcessDocumentImport($batch->id, $batch->generation));
        } catch (Throwable $error) {
            report($error);
            ImportBatch::query()->whereKey($batch->id)->where('generation', $batch->generation)
                ->whereIn('status', ['queued', 'processing'])
                ->update(['status' => 'failed', 'error_summary' => 'Antrean impor tidak tersedia. Coba ulangi.']);
        }
    }
}
