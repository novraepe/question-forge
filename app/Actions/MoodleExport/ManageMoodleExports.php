<?php

namespace App\Actions\MoodleExport;

use App\Actions\QuestionBank\QuestionBankFilters;
use App\Jobs\ProcessMoodleExport;
use App\Models\ExportJob;
use App\Models\Organization;
use App\Models\Question;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

class ManageMoodleExports
{
    public const int MaxQuestions = 200;

    private const string QueueUnavailable = 'Antrean ekspor tidak tersedia. Buat ekspor baru.';

    public function __construct(private QuestionBankFilters $filters) {}

    /** @param array<string, mixed> $input */
    public function start(Organization $organization, User $user, array $input): ExportJob
    {
        $atomicQueue = config('queue.default') === 'database'
            && (config('queue.connections.database.connection') ?? config('database.default')) === config('database.default');

        $job = DB::transaction(function () use ($organization, $user, $input, $atomicQueue): ExportJob {
            $scope = Organization::query()->lockForUpdate()->findOrFail($organization->id);
            $query = $this->visibleQuestions($scope, $user);
            $mode = $input['mode'];
            $requested = [];

            if ($mode === 'selection') {
                $requested = array_map(strtolower(...), $input['question_ids']);
                $query->whereKey($requested);
            } elseif ($mode === 'category') {
                $query->whereIn('category_id', $this->categoryTree($scope, strtolower($input['category_id'])));
            }

            $filters = $mode === 'filter' ? ($input['filters'] ?? []) : [];
            $questions = $this->filters->apply($query, $filters)->limit(self::MaxQuestions + 1)->get(['id', 'version']);

            if ($mode === 'selection') {
                abort_unless($questions->count() === count($requested), 404);
            }

            if ($questions->isEmpty()) {
                throw ValidationException::withMessages(['export' => 'Tidak ada soal untuk diekspor.']);
            }

            if ($questions->count() > self::MaxQuestions) {
                throw ValidationException::withMessages(['export' => 'Ekspor memuat maksimal '.self::MaxQuestions.' soal. Persempit pilihan.']);
            }

            $disk = config('moodle-export.disk');
            if (! is_string($disk) || $disk === '' || $disk === 'public' || config('filesystems.disks.'.$disk.'.visibility') === 'public') {
                throw ValidationException::withMessages(['export' => 'Penyimpanan privat ekspor belum dikonfigurasi. Hubungi administrator.']);
            }

            $job = $scope->exportJobs()->create([
                'requested_by' => $user->id, 'format' => 'moodle_xml', 'mode' => $mode,
                'selection' => $questions->map(fn (Question $question): array => ['id' => $question->id, 'version' => $question->version])->all(),
                'disk' => $disk, 'status' => 'queued',
                'question_count' => $questions->count(), 'exporter_version' => WriteMoodleXml::Version,
            ]);

            if ($atomicQueue) {
                try {
                    Bus::dispatch((new ProcessMoodleExport($job->id))->beforeCommit());
                } catch (Throwable) {
                    throw ValidationException::withMessages(['export' => self::QueueUnavailable]);
                }
            }

            return $job;
        }, attempts: 3);

        if (! $atomicQueue) {
            try {
                Bus::dispatch(new ProcessMoodleExport($job->id));
            } catch (Throwable $error) {
                report($error);
                ExportJob::query()->whereKey($job->id)->where('status', 'queued')->update([
                    'status' => 'failed', 'errors' => json_encode([ExportValidationFailure::issue('queue', self::QueueUnavailable)], JSON_THROW_ON_ERROR),
                ]);
            }
        }

        return $job;
    }

    /** @return Builder<Question> */
    public function visibleQuestions(Organization $organization, User $user): Builder
    {
        Gate::forUser($user)->authorize('create', [ExportJob::class, $organization]);
        $role = $organization->roleOf($user);
        abort_if($role === null, 404);

        return $organization->questions()->getQuery()->visibleTo($user, $role);
    }

    /** @return list<string> */
    private function categoryTree(Organization $organization, string $root): array
    {
        $categories = $organization->categories()->get(['id', 'parent_id']);
        abort_unless($categories->contains('id', $root), 404);
        $children = $categories->groupBy('parent_id');
        $seen = [$root => true];
        $pending = [$root];

        while ($pending !== []) {
            $id = array_pop($pending);

            foreach ($children->get($id, []) as $child) {
                if (! isset($seen[$child->id])) {
                    $seen[$child->id] = true;
                    $pending[] = $child->id;
                }
            }
        }

        return array_keys($seen);
    }
}
