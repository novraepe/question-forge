<?php

namespace App\Actions\Ai;

use App\Actions\Ai\Providers\AiProviders;
use App\Jobs\ProcessAiJob;
use App\Models\AiJob;
use App\Models\AiTask;
use App\Models\Organization;
use App\Models\Question;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

class ManageAiJobs
{
    private const string QueueUnavailable = 'Antrean AI tidak tersedia. Coba lagi.';

    public function __construct(private AiProviders $providers, private AiPrompt $prompt, private AiCandidates $candidates) {}

    /** @param array<string, mixed> $input */
    public function start(Organization $organization, User $actor, array $input): AiJob
    {
        $atomicQueue = config('queue.default') === 'database'
            && (config('queue.connections.database.connection') ?? config('database.default')) === config('database.default');
        [$job, $dispatch] = DB::transaction(function () use ($organization, $actor, $input, $atomicQueue): array {
            $scope = Organization::query()->lockForUpdate()->findOrFail($organization->id);
            Gate::forUser($actor)->authorize('create', [Question::class, $scope]);
            $key = strtolower($input['idempotency_key']);
            $existing = $scope->aiJobs()->where('user_id', $actor->id)->where('idempotency_key', $key)->first();

            if ($existing !== null) {
                Gate::forUser($actor)->authorize('view', $existing);

                return [$existing, false];
            }

            $provider = $this->providers->configured();

            if ($provider === null) {
                throw ValidationException::withMessages(['ai' => 'Provider AI belum dikonfigurasi. Hubungi administrator.']);
            }

            $usage = $this->usage($scope, $actor);
            if ($usage['organization']['jobs'] >= $usage['organization']['limit'] || $usage['user']['jobs'] >= $usage['user']['limit']) {
                throw ValidationException::withMessages(['ai' => 'Kuota AI hari ini telah habis. Coba lagi besok.']);
            }

            $task = AiTask::from($input['task']);
            $source = $task === AiTask::Generate ? null : $scope->questions()->whereKey($input['question_id'])->firstOrFail();

            if ($source !== null) {
                Gate::forUser($actor)->authorize('view', $source);
                $source->load('answers');
            }

            $payload = $this->payload($scope, $task, $source, $input);

            $job = $scope->aiJobs()->create([
                ...$provider,
                'user_id' => $actor->id,
                'question_id' => $source?->id,
                'source_version' => $source?->version,
                'idempotency_key' => $key,
                'task' => $task,
                'prompt_version' => AiPrompt::Version,
                'input_payload' => $payload,
                'status' => 'queued',
            ]);

            if ($atomicQueue) {
                try {
                    Bus::dispatch((new ProcessAiJob($job->id))->beforeCommit());
                } catch (Throwable) {
                    throw ValidationException::withMessages(['ai' => self::QueueUnavailable]);
                }
            }

            return [$job, ! $atomicQueue];
        }, attempts: 3);

        if ($dispatch) {
            try {
                Bus::dispatch(new ProcessAiJob($job->id));
            } catch (Throwable) {
                AiJob::query()->whereKey($job->id)->where('status', 'queued')->update([
                    'status' => 'failed', 'error_code' => 'queue_unavailable',
                    'error_message' => self::QueueUnavailable, 'finished_at' => now(),
                ]);
            }
        }

        return $job;
    }

    public function cancel(AiJob $job, User $actor): void
    {
        DB::transaction(function () use ($job, $actor): void {
            $locked = AiJob::query()->lockForUpdate()->findOrFail($job->id);
            Gate::forUser($actor)->authorize('view', $locked);

            if (! in_array($locked->status, ['queued', 'processing'], true)) {
                throw ValidationException::withMessages(['ai' => 'Permintaan ini sudah selesai diproses.']);
            }

            $locked->update(['status' => 'cancelled', 'finished_at' => now()]);
        }, attempts: 3);
    }

    /** @return array{organization: array{jobs: int, limit: int}, user: array{jobs: int, limit: int, input_tokens: int, output_tokens: int}} */
    public function usage(Organization $organization, User $actor): array
    {
        $today = now()->startOfDay();
        $jobs = $organization->aiJobs()->where('created_at', '>=', $today)->where('created_at', '<', $today->copy()->addDay());
        $organizationJobs = (clone $jobs)->count();
        $personal = $jobs->where('user_id', $actor->id)->selectRaw(
            'count(*) as total_jobs, coalesce(sum(input_tokens), 0) as input_usage, coalesce(sum(output_tokens), 0) as output_usage',
        )->first();

        return [
            'organization' => ['jobs' => $organizationJobs, 'limit' => max(0, (int) config('ai-assistant.daily_organization_jobs'))],
            'user' => [
                'jobs' => (int) $personal?->getAttribute('total_jobs'), 'limit' => max(0, (int) config('ai-assistant.daily_user_jobs')),
                'input_tokens' => (int) $personal?->getAttribute('input_usage'), 'output_tokens' => (int) $personal?->getAttribute('output_usage'),
            ],
        ];
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function payload(Organization $organization, AiTask $task, ?Question $source, array $input): array
    {
        $context = array_filter(Arr::only($input, ['topic', 'grade', 'objectives', 'reference', 'instructions', 'language', 'difficulty', 'bloom_level']), is_string(...));
        $context = array_map(fn (string $text): string => $this->prompt->redact($text, 3500), $context);
        $context['language'] = $context['language'] ?? 'Bahasa Indonesia';

        if ($source === null) {
            $subject = $organization->subjects()->whereKey($input['subject_id'])->where('is_active', true)->first();
            if ($subject === null) {
                throw ValidationException::withMessages(['subject_id' => 'Mata pelajaran sudah tidak tersedia.']);
            }

            return ['subject_id' => $subject->id, 'context' => [
                ...$context, 'subject' => $this->prompt->redact($subject->name, 255), 'question_type' => $input['question_type'], 'count' => (int) $input['count'],
            ]];
        }

        $context['question'] = $this->prompt->questionContext($source);

        if ($task === AiTask::Distractors) {
            $remaining = 12 - $source->answers->count();
            if (! $source->question_type->isMultipleChoice() || $remaining < 1) {
                throw ValidationException::withMessages(['task' => 'Saran pengecoh memerlukan soal pilihan ganda dengan ruang untuk pilihan tambahan.']);
            }

            $context['count'] = min(3, $remaining);
        }

        return ['context' => $context, 'draft' => $this->candidates->snapshot($source)];
    }
}
