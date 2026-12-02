<?php

namespace App\Console\Commands;

use App\Models\AiJob;
use App\Models\ExportJob;
use App\Models\ImportBatch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class CheckOperations extends Command
{
    protected $signature = 'questionforge:ops:check {--json : Print a machine-readable status snapshot}';

    protected $description = 'Report database queue depth, ready-job age, and recent workflow failures';

    public function handle(): int
    {
        try {
            $report = $this->status();
        } catch (Throwable) {
            if ($this->option('json')) {
                $this->line('{"status":"unavailable"}');
            } else {
                $this->error('Status operasi tidak tersedia. Periksa koneksi database dan migrasi.');
            }

            return self::FAILURE;
        }

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        }

        $this->line('Database dapat diakses. Driver antrean '.$report['queue_driver'].'.');
        $this->table(['Antrean', 'Total', 'Siap', 'Dipesan', 'Tertunda', 'Paling lama siap (detik)'],
            array_map(fn (string $name, array $queue): array => [$name, ...$queue], array_keys($report['queues']), array_values($report['queues'])));
        $this->table(['Gagal dalam 24 jam', 'Jumlah'], collect($report['failed_last_24h'])
            ->map(fn (int $count, string $name): array => [$name, $count])->values()->all());

        return self::SUCCESS;
    }

    /**
     * @return array{status: string, queue_driver: string, queues: array<string, array{total: int, ready: int, reserved: int, delayed: int, oldest_ready_seconds: int|null}>, failed_last_24h: array<string, int>}
     */
    private function status(): array
    {
        $at = now();
        $timestamp = $at->getTimestamp();
        $cutoff = $at->copy()->subDay();
        $database = DB::connection(config('queue.connections.database.connection'));
        $rows = $database->table(config('queue.connections.database.table', 'jobs'))
            ->selectRaw('queue, COUNT(*) as depth, SUM(CASE WHEN reserved_at IS NOT NULL THEN 1 ELSE 0 END) as reserved')
            ->selectRaw('SUM(CASE WHEN reserved_at IS NULL AND available_at <= ? THEN 1 ELSE 0 END) as ready', [$timestamp])
            ->selectRaw('MIN(CASE WHEN reserved_at IS NULL AND available_at <= ? THEN available_at END) as oldest_ready', [$timestamp])
            ->groupBy('queue')->orderBy('queue')->get()->keyBy('queue');
        $queues = [];

        foreach (array_unique(['default', 'imports', 'ai', 'exports', ...$rows->keys()->all()]) as $name) {
            $row = $rows->get($name);
            $total = (int) ($row->depth ?? 0);
            $ready = (int) ($row->ready ?? 0);
            $reserved = (int) ($row->reserved ?? 0);
            $queues[$name] = [
                'total' => $total, 'ready' => $ready, 'reserved' => $reserved, 'delayed' => $total - $ready - $reserved,
                'oldest_ready_seconds' => isset($row->oldest_ready) ? $timestamp - (int) $row->oldest_ready : null,
            ];
        }

        $failedDriver = config('queue.failed.driver');
        $failed = in_array($failedDriver, ['database', 'database-uuids'], true)
            ? DB::connection(config('queue.failed.database'))->table(config('queue.failed.table', 'failed_jobs'))->where('failed_at', '>=', $cutoff)->count()
            : 0;

        return [
            'status' => 'ok', 'queue_driver' => (string) config('queue.default'), 'queues' => $queues,
            'failed_last_24h' => [
                'worker' => $failed,
                'imports' => ImportBatch::query()->where('status', 'failed')->where('updated_at', '>=', $cutoff)->count(),
                'ai' => AiJob::query()->whereIn('status', ['failed', 'completed_with_warnings'])->where('finished_at', '>=', $cutoff)->count(),
                'exports' => ExportJob::query()->where('status', 'failed')->where('updated_at', '>=', $cutoff)->count(),
            ],
        ];
    }
}
