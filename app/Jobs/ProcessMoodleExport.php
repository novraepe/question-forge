<?php

namespace App\Jobs;

use App\Actions\MoodleExport\ExportValidationFailure;
use App\Actions\MoodleExport\RunMoodleExport;
use App\Models\ExportJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessMoodleExport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public bool $failOnTimeout = true;

    public function __construct(public string $exportJobId, bool $quizPackage = false)
    {
        if ($quizPackage) {
            $this->timeout = 180;
            $this->failOnTimeout = false;
            $this->onQueue('moodle-packages');
            $this->onConnection(config('queue.default') === 'sync' ? 'sync' : 'moodle-packages');

            return;
        }

        $this->onQueue('exports');
    }

    /** @return list<WithoutOverlapping> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping($this->exportJobId))->releaseAfter(15)->expireAfter($this->timeout === 180 ? 230 : 85)];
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
            $this->markFailed('preflight', $error->issues);
        }
    }

    public function failed(?Throwable $error): void
    {
        $this->markFailed('job_failed', [ExportValidationFailure::issue('export', 'Ekspor gagal setelah diproses oleh worker. Buat ekspor baru.')]);
    }

    /** @param list<array{question_id: string|null, name: string|null, field: string, message: string}> $issues */
    private function markFailed(string $reason, array $issues): void
    {
        $updated = ExportJob::query()->whereKey($this->exportJobId)->whereIn('status', ['queued', 'processing'])->update([
            'status' => 'failed', 'errors' => json_encode($issues, JSON_THROW_ON_ERROR),
        ]);

        if ($updated === 1) {
            Log::warning('moodle_export.failure', ['job_id' => $this->exportJobId, 'status' => 'failed', 'reason' => $reason]);
        }
    }
}
