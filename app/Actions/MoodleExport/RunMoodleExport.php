<?php

namespace App\Actions\MoodleExport;

use App\Models\ExportJob;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class RunMoodleExport
{
    public function __construct(
        private ManageMoodleExports $exports,
        private PrepareMoodleQuestion $prepare,
        private WriteMoodleXml $writer,
        private ValidateMoodleXml $validate,
    ) {}

    public function handle(string $id): void
    {
        $started = hrtime(true);
        $job = DB::transaction(function () use ($id): ?ExportJob {
            $job = ExportJob::query()->lockForUpdate()->find($id);

            if ($job === null || ! in_array($job->status, ['queued', 'processing'], true)) {
                return null;
            }

            $job->update(['status' => 'processing']);

            return $job;
        });

        if ($job === null) {
            return;
        }

        $user = $job->requested_by === null ? null : User::query()->find($job->requested_by);
        if ($user === null || ! Gate::forUser($user)->allows('view', $job)) {
            $this->fail('permissions', 'Akses pemohon untuk mengekspor soal telah dicabut.');
        }
        if ($job->exporter_version !== WriteMoodleXml::Version || $job->selection === []) {
            $this->fail('selection', 'Versi atau pilihan ekspor sudah tidak tersedia. Buat ekspor baru.');
        }

        [$questions, $categories] = DB::transaction(function () use ($job, $user): array {
            $scope = Organization::query()->lockForUpdate()->findOrFail($job->organization_id);

            // Current visibility is checked again before capturing the selected versions.
            if (! Gate::forUser($user)->allows('create', [ExportJob::class, $scope])) {
                $this->fail('permissions', 'Akses pemohon untuk mengekspor soal telah dicabut.');
            }

            $questions = $this->exports->visibleQuestions($scope, $user)->whereKey(array_column($job->selection, 'id'))
                ->with(['answers', 'media', 'tags' => fn ($tags) => $tags->orderBy('name')->orderBy('question_tags.id')])
                ->get()->keyBy('id');

            return [$questions, $scope->categories()->get(['id', 'name', 'parent_id'])->keyBy('id')->all()];
        }, attempts: 3);

        $spool = tmpfile();
        if ($spool === false) {
            throw new RuntimeException('Unable to create the Moodle XML spool.');
        }

        $objectPath = "moodle-exports/{$job->organization_id}/{$id}/".Str::ulid().'.xml';
        $disk = Storage::disk($job->disk);
        $attemptedWrite = false;
        $published = false;

        try {
            $file = stream_get_meta_data($spool)['uri'] ?? null;
            if (! is_string($file)) {
                throw new RuntimeException('Unable to locate the Moodle XML spool.');
            }

            $xml = $this->writer->start($file);
            $expected = [];
            $warnings = [];
            $errors = [];
            $currentCategory = null;

            foreach ($job->selection as $selection) {
                $question = $questions->get($selection['id']);
                if ($question === null || $question->version !== $selection['version']) {
                    $errors[] = [
                        ...ExportValidationFailure::issue('selection', 'Soal berubah atau tidak lagi dapat diakses. Pilih ulang soal.', $question),
                        'question_id' => $selection['id'],
                    ];

                    continue;
                }

                $prepared = null;
                try {
                    $prepared = $this->prepare->handle($job->organization, $user, $question, $categories);
                } catch (ExportValidationFailure $error) {
                    array_push($errors, ...$error->issues);
                }

                if ($prepared === null || $errors !== []) {
                    continue;
                }

                if ($currentCategory !== $prepared['category']) {
                    $currentCategory = $prepared['category'];
                    $this->writer->category($xml, $currentCategory);
                }

                $expected[] = $this->writer->question($xml, $prepared);
                array_push($warnings, ...$prepared['warnings']);
                $xml->flush();

                $size = fstat($spool)['size'] ?? 0;
                if ($size > WriteMoodleXml::MaxBytes) {
                    $this->fail('file', 'Ukuran XML melebihi 32 MiB. Pecah pilihan soal menjadi beberapa ekspor.');
                }
            }

            if ($errors !== []) {
                throw new ExportValidationFailure($errors);
            }

            $xml->endDocument();
            $xml->flush();
            unset($xml);
            $size = fstat($spool)['size'] ?? 0;
            if ($size > WriteMoodleXml::MaxBytes) {
                $this->fail('file', 'Ukuran XML melebihi 32 MiB. Pecah pilihan soal menjadi beberapa ekspor.');
            }

            $this->validate->handle($file, $expected);
            rewind($spool);
            $attemptedWrite = true;

            if (! $disk->put($objectPath, $spool, ['visibility' => 'private'])) {
                throw new RuntimeException('Unable to write the Moodle XML artifact.');
            }

            $status = $warnings === [] ? 'completed' : 'completed_with_warnings';
            $published = DB::transaction(function () use ($id, $objectPath, $size, $warnings, $status): bool {
                $record = ExportJob::query()->lockForUpdate()->findOrFail($id);
                if ($record->status !== 'processing') {
                    return false;
                }

                $record->update([
                    'status' => $status,
                    'warnings' => $warnings, 'file_path' => $objectPath, 'file_size' => $size,
                    'expires_at' => now()->addDays(max(1, (int) config('moodle-export.retention_days'))),
                ]);

                return true;
            }, attempts: 3);

            if ($published) {
                Log::info('moodle_export.completed', [
                    'job_id' => $id, 'organization_id' => $job->organization_id, 'user_id' => $user->id,
                    'status' => $status, 'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
                    'questions' => count($expected), 'bytes' => $size,
                ]);
            }
        } finally {
            fclose($spool);
            if ($attemptedWrite && ! $published) {
                $disk->delete($objectPath);
            }
        }
    }

    private function fail(string $field, string $message): never
    {
        throw new ExportValidationFailure([ExportValidationFailure::issue($field, $message)]);
    }
}
