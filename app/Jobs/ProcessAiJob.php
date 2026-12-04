<?php

namespace App\Jobs;

use App\Actions\Ai\Providers\ProviderFailure;
use App\Actions\Ai\RunAiJob;
use App\Models\AiJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessAiJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public bool $failOnTimeout = true;

    public function __construct(public string $aiJobId)
    {
        $this->onQueue('ai');
    }

    /** @return list<WithoutOverlapping> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping($this->aiJobId))->releaseAfter(10)->expireAfter(85)];
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [5, 15];
    }

    public function handle(RunAiJob $runner): void
    {
        try {
            $runner->handle($this->aiJobId);
        } catch (ProviderFailure $error) {
            if ($error->retryable && $this->attempts() < $this->tries && $this->job?->getConnectionName() !== 'sync') {
                throw $error;
            }

            $this->markFailed($error->reason, $error->getMessage());
        } catch (Throwable $error) {
            Log::error('ai_assistant.internal_failure', ['job_id' => $this->aiJobId, 'exception_type' => $error::class]);
            $this->markFailed('internal_failure', 'Permintaan AI gagal diproses. Buat permintaan baru.');
        }
    }

    public function failed(?Throwable $error): void
    {
        $this->markFailed('job_failed', 'Permintaan AI gagal setelah percobaan antrean.');
    }

    private function markFailed(string $reason, string $message): void
    {
        AiJob::query()->whereKey($this->aiJobId)->whereNull('generation_parts')->whereIn('status', ['queued', 'processing'])->update([
            'status' => 'failed', 'error_code' => $reason, 'error_message' => $message, 'finished_at' => now(),
        ]);
        Log::warning('ai_assistant.failure', ['job_id' => $this->aiJobId, 'reason' => $reason]);
    }
}
