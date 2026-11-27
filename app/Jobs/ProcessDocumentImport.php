<?php

namespace App\Jobs;

use App\Actions\DocumentImport\InvalidImportDocument;
use App\Actions\DocumentImport\RunDocumentImport;
use App\Models\ImportBatch;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessDocumentImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public bool $failOnTimeout = true;

    public function __construct(public string $batchId, public int $generation)
    {
        $this->onQueue('imports');
    }

    /** @return list<WithoutOverlapping> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping($this->batchId.'-'.$this->generation))->releaseAfter(15)->expireAfter(85)];
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [5, 15];
    }

    public function handle(RunDocumentImport $runner): void
    {
        try {
            $runner->handle($this->batchId, $this->generation);
        } catch (InvalidImportDocument $exception) {
            $this->markFailed('invalid_document', $exception->getMessage());
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->markFailed('job_failed', 'Proses impor gagal. Coba ulangi atau unggah kembali dokumen.');
    }

    private function markFailed(string $reason, string $message): void
    {
        $updated = ImportBatch::query()->whereKey($this->batchId)->where('generation', $this->generation)
            ->whereIn('status', ['queued', 'processing'])->update(['status' => 'failed', 'error_summary' => $message]);

        if ($updated === 1) {
            Log::warning('document_import.failure', ['batch_id' => $this->batchId, 'status' => 'failed', 'reason' => $reason]);
        }
    }
}
