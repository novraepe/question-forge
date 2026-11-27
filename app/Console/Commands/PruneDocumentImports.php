<?php

namespace App\Console\Commands;

use App\Models\ImportBatch;
use App\Models\Organization;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class PruneDocumentImports extends Command
{
    private const array TerminalStatuses = ['completed', 'completed_with_warnings', 'failed', 'cancelled'];

    protected $signature = 'questionforge:imports:prune';

    protected $description = 'Remove retained import sources and parsed content after terminal batches expire';

    public function handle(): int
    {
        $cutoff = now()->subDays(max(1, (int) config('document-import.retention_days')));
        $removed = 0;
        $failed = 0;

        ImportBatch::query()->whereNull('purged_at')->whereIn('status', self::TerminalStatuses)
            ->where('updated_at', '<=', $cutoff)->select(['id', 'organization_id'])
            ->chunkById(50, function ($batches) use ($cutoff, &$removed, &$failed): void {
                foreach ($batches as $batch) {
                    try {
                        $removed += (int) $this->prune($batch, $cutoff);
                    } catch (Throwable $error) {
                        $failed++;
                        Log::warning('document_import.retention_failed', [
                            'batch_id' => $batch->id, 'organization_id' => $batch->organization_id,
                            'exception_type' => $error::class,
                        ]);
                    }
                }
            });

        $this->info("Bersih: {$removed} batch. Gagal: {$failed} batch.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function prune(ImportBatch $candidate, \DateTimeInterface $cutoff): bool
    {
        return DB::transaction(function () use ($candidate, $cutoff): bool {
            $organization = Organization::query()->lockForUpdate()->findOrFail($candidate->organization_id);
            $batch = $organization->imports()->whereKey($candidate->id)->whereNull('purged_at')
                ->whereIn('status', self::TerminalStatuses)->where('updated_at', '<=', $cutoff)->lockForUpdate()->first();

            if ($batch === null) {
                return false;
            }

            $disk = Storage::disk($batch->disk);
            $paths = array_unique([
                $batch->file_path,
                ...array_column($batch->assets ?? [], 'path'),
                ...$disk->allFiles("question-imports/{$organization->id}/{$batch->id}"),
            ]);
            $referenced = $organization->questionMedia()->where('disk', $batch->disk)
                ->whereIn('path', $paths)->pluck('path')->all();

            foreach (array_diff($paths, $referenced) as $path) {
                if (! $disk->delete($path) && $disk->exists($path)) {
                    throw new \RuntimeException('Unable to remove an expired import object.');
                }
            }

            $batch->items()->update(['raw_content' => '[]', 'parsed_payload' => '[]', 'warnings' => '[]', 'errors' => '[]']);
            $batch->update(['assets' => null, 'purged_at' => now()]);

            return true;
        }, attempts: 3);
    }
}
