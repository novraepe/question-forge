<?php

namespace App\Jobs;

use App\Actions\MoodleExport\ExportValidationFailure;
use App\Actions\MoodleExport\RunMoodleExport;
use App\Models\ExportJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

class ProcessMoodleExport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public bool $failOnTimeout = true;

    public function __construct(public string $exportJobId)
    {
        $this->onQueue('exports');
    }

    /** @return list<WithoutOverlapping> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping($this->exportJobId))->releaseAfter(15)->expireAfter(85)];
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [5, 15];
    }

    public function handle(RunMoodleExport $runner): void
    {
        try {
            $runner->handle($this->exportJobId);
        } catch (ExportValidationFailure $error) {
            $this->markFailed($error->issues);
        }
    }

    public function failed(?Throwable $error): void
    {
        $this->markFailed([ExportValidationFailure::issue('export', 'Ekspor gagal setelah diproses oleh worker. Buat ekspor baru.')]);
    }

    /** @param list<array{question_id: string|null, name: string|null, field: string, message: string}> $issues */
    private function markFailed(array $issues): void
    {
        ExportJob::query()->whereKey($this->exportJobId)->whereIn('status', ['queued', 'processing'])->update([
            'status' => 'failed', 'errors' => json_encode($issues, JSON_THROW_ON_ERROR),
        ]);
    }
}
