<?php

namespace App\Console\Commands;

use App\Models\AiJob;
use Illuminate\Console\Command;

class PruneAiPayloads extends Command
{
    protected $signature = 'questionforge:ai:prune';

    protected $description = 'Remove expired AI inputs and outputs while keeping job and usage records';

    public function handle(): int
    {
        $cutoff = now()->subDays(max(1, (int) config('ai-assistant.retention_days')));
        $expired = AiJob::query()->where('finished_at', '<=', $cutoff);

        (clone $expired)->where('status', 'completed')->update(['input_payload' => null, 'output_payload' => null, 'status' => 'expired']);
        $expired->whereIn('status', ['failed', 'cancelled'])->whereNotNull('input_payload')->update(['input_payload' => null, 'output_payload' => null]);

        return self::SUCCESS;
    }
}
