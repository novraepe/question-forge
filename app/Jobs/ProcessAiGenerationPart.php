<?php

namespace App\Jobs;

use App\Actions\Ai\AiGeneration;
use App\Actions\Ai\Providers\ProviderFailure;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessAiGenerationPart implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public bool $failOnTimeout = true;

    public function __construct(public string $aiJobId, public int $part, public int $round)
    {
        $this->onQueue('ai');
    }

    /** @return list<WithoutOverlapping> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping($this->aiJobId.':'.$this->part.':'.$this->round))->releaseAfter(10)->expireAfter(85)];
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [5, 15];
    }

    public function handle(AiGeneration $generation): void
    {
        try {
            $generation->run($this->aiJobId, $this->part, $this->round);
        } catch (ProviderFailure $error) {
            if ($error->retryable && $this->attempts() < $this->tries && $this->job?->getConnectionName() !== 'sync') {
                throw $error;
            }

            $generation->fail($this->aiJobId, $this->part, $this->round, $error->getMessage(), reason: $error->reason);
        }
    }

    public function failed(?Throwable $error): void
    {
        Log::warning('ai_assistant.generation_worker_failed', ['job_id' => $this->aiJobId, 'part' => $this->part, 'exception_type' => $error === null ? null : $error::class]);
        app(AiGeneration::class)->fail($this->aiJobId, $this->part, $this->round, 'Bagian ini gagal setelah percobaan antrean.');
    }
}
