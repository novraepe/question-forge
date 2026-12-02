<?php

namespace App\Actions\MoodleExport;

use App\Actions\PrivateStorage;
use App\Actions\QuestionBank\QuestionBankFilters;
use App\Jobs\ProcessMoodleExport;
use App\Jobs\QueueConnection;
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

    public function __construct(private QuestionBankFilters $filters, private MoodleQuizSettings $moodle) {}

    /** @param array<string, mixed> $input */
    public function start(Organization $organization, User $user, array $input): ExportJob
    {
        $package = ($input['format'] ?? null) === 'moodle_mbz';
        $connection = $package && config('queue.default') !== 'sync' ? 'moodle-packages' : null;
        $atomicQueue = QueueConnection::sharesApplicationTransaction($connection);

        [$job, $created] = DB::transaction(function () use ($organization, $user, $input, $atomicQueue, $package): array {
            $scope = Organization::query()->lockForUpdate()->findOrFail($organization->id);
            $query = $this->visibleQuestions($scope, $user);
            $mode = $input['mode'];
            $requested = [];
            $quizSettings = null;
            if ($package) {
                $course = collect($this->moodle->courses($scope, $user))->firstWhere('id', (int) $input['course_id']);
                if ($course === null) {
                    throw ValidationException::withMessages(['course_id' => 'Kursus Moodle tidak tersedia bagi akun ini.']);
                }

                $existing = $scope->exportJobs()->where('requested_by', $user->id)->where('request_key', $input['request_key'])->first();
                if ($existing !== null) {
                    return [$existing, false];
                }

                $quizSettings = [
                    'course_id' => $course['id'], 'course_name' => $course['name'],
                    'base_url' => $this->moodle->settings($scope)['base_url'],
                    'title' => $input['title'], 'maximum_grade' => (string) $input['maximum_grade'],
                ];
            }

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
            if ($package) {
                $positions = array_flip($requested);
                $questions = $questions->sortBy(fn (Question $question): int => $positions[$question->id])->values();
                if ($questions->pluck('version')->all() !== array_map(intval(...), $input['question_versions'])) {
                    throw ValidationException::withMessages(['question_ids' => 'Pilihan soal berubah. Muat ulang Bank Soal dan pilih kembali.']);
                }
            }

            if ($questions->isEmpty()) {
                throw ValidationException::withMessages(['export' => 'Tidak ada soal untuk diekspor.']);
            }

            if ($questions->count() > self::MaxQuestions) {
                throw ValidationException::withMessages(['export' => 'Ekspor memuat maksimal '.self::MaxQuestions.' soal. Persempit pilihan.']);
            }

            $disk = PrivateStorage::diskName(config('moodle-export.disk'));
            if ($disk === null) {
                throw ValidationException::withMessages(['export' => 'Penyimpanan privat ekspor belum dikonfigurasi. Hubungi administrator.']);
            }

            $marks = $package ? ($input['question_marks'] ?? []) : [];
            $selection = $questions->values()->map(function (Question $question, int $index) use ($marks): array {
                $item = ['id' => $question->id, 'version' => $question->version];
                if (isset($marks[$index])) {
                    $item['mark'] = (string) $marks[$index];
                }

                return $item;
            })->all();

            $job = $scope->exportJobs()->create([
                'requested_by' => $user->id, 'format' => $package ? 'moodle_mbz' : 'moodle_xml', 'mode' => $mode,
                'selection' => $selection,
                'disk' => $disk, 'status' => 'queued',
                'question_count' => $questions->count(), 'exporter_version' => $package ? BuildMoodleQuizPackage::version() : WriteMoodleXml::Version,
                'request_key' => $package ? $input['request_key'] : null, 'quiz_settings' => $quizSettings,
            ]);

            if ($atomicQueue) {
                try {
                    Bus::dispatch((new ProcessMoodleExport($job->id, $package))->beforeCommit());
                } catch (Throwable) {
                    throw ValidationException::withMessages(['export' => self::QueueUnavailable]);
                }
            }

            return [$job, true];
        }, attempts: 3);

        if ($created && ! $atomicQueue) {
            try {
                Bus::dispatch(new ProcessMoodleExport($job->id, $package));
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
