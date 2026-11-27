<?php

namespace App\Console\Commands;

use App\Models\QuestionMedia;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PruneQuestionUploads extends Command
{
    protected $signature = 'questionforge:media:prune';

    protected $description = 'Remove expired images that were never attached to a question';

    public function handle(): int
    {
        $cutoff = now()->subDay();

        QuestionMedia::query()->whereNull('question_id')->where('created_at', '<=', $cutoff)
            ->chunkById(100, function ($rows) use ($cutoff): void {
                foreach ($rows as $candidate) {
                    DB::transaction(function () use ($candidate, $cutoff): void {
                        $media = QuestionMedia::query()->whereKey($candidate->id)->whereNull('question_id')
                            ->where('created_at', '<=', $cutoff)->lockForUpdate()->first();

                        if ($media === null) {
                            return;
                        }

                        $disk = Storage::disk($media->disk);

                        if ($disk->delete($media->path) || ! $disk->exists($media->path)) {
                            $media->delete();
                        }
                    });
                }
            });

        return self::SUCCESS;
    }
}
