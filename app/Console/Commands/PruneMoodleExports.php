<?php

namespace App\Console\Commands;

use App\Models\ExportJob;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PruneMoodleExports extends Command
{
    protected $signature = 'questionforge:exports:prune';

    protected $description = 'Remove expired Moodle XML files and keep export history';

    public function handle(): int
    {
        $cutoff = now();
        ExportJob::query()->where('expires_at', '<=', $cutoff)->whereNotNull('file_path')
            ->chunkById(100, function ($rows) use ($cutoff): void {
                foreach ($rows as $row) {
                    DB::transaction(function () use ($row, $cutoff): void {
                        $job = ExportJob::query()->where('expires_at', '<=', $cutoff)->lockForUpdate()->findOrFail($row->id);
                        if ($job->file_path === null) {
                            return;
                        }

                        $disk = Storage::disk($job->disk);
                        if ($disk->delete($job->file_path) || ! $disk->exists($job->file_path)) {
                            $job->update(['status' => 'expired', 'file_path' => null]);
                        }
                    });
                }
            });

        return self::SUCCESS;
    }
}
