<?php

namespace App\Actions\Ai;

use App\Actions\Ai\Providers\AiProviders;
use App\Jobs\ProcessAiJob;
use App\Jobs\QueueConnection;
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
use SensitiveParameter;
use Throwable;

class ManageAiJobs
{
    private const string QueueUnavailable = 'Antrean AI tidak tersedia. Coba lagi.';

    public function __construct(private AiProviders $providers, private AiPrompt $prompt, private AiCandidates $candidates, private AiGeneration $generation, private AiSettings $settings) {}

    /** @param array<string, mixed> $input */
    public function start(Organization $organization, User $actor, array $input): AiJob
    {
        $atomicQueue = QueueConnection::sharesApplicationTransaction();
        [$job, $dispatch] = DB::transaction(function () use ($organization, $actor, $input, $atomicQueue): array {
            $scope = Organization::query()->lockForUpdate()->findOrFail($organization->id);
            Gate::forUser($actor)->authorize('create', [Question::class, $scope]);
            $key = strtolower($input['idempotency_key']);
            $existing = $scope->aiJobs()->where('user_id', $actor->id)->where('idempotency_key', $key)->first();

            if ($existing !== null) {
                Gate::forUser($actor)->authorize('view', $existing);

                return [$existing, false];
            }

            $configuration = $this->settings->get(AiSettings::Assistant);
            $provider = $this->providers->configured($configuration);

            if ($provider === null) {
                throw ValidationException::withMessages(['ai' => 'Provider AI belum dikonfigurasi. Hubungi administrator.']);
            }

            $usage = $this->usage($scope, $actor, $configuration);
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
            $payload['ai_destination'] = $this->settings->fingerprint(AiSettings::Assistant, $configuration);
            $composition = $payload['composition'] ?? null;

            $job = $scope->aiJobs()->create([
                ...$provider,
                'user_id' => $actor->id,
                'question_id' => $source?->id,
                'source_version' => $source?->version,
                'idempotency_key' => $key,
                'task' => $task,
                'prompt_version' => $composition === null ? AiPrompt::Version : AiPrompt::CompositionVersion,
                'input_payload' => $payload,
                'status' => 'queued',
                'generation_parts' => $composition === null ? null : $this->generation->parts($composition),
            ]);

            if ($atomicQueue) {
                try {
                    $this->dispatch($job, true);
                } catch (Throwable) {
                    throw ValidationException::withMessages(['ai' => self::QueueUnavailable]);
                }
            }

            return [$job, ! $atomicQueue];
        }, attempts: 3);

        if ($dispatch) {
            try {
                $this->dispatch($job, false);
            } catch (Throwable) {
                AiJob::query()->whereKey($job->id)->where('status', 'queued')->update([
                    'status' => 'failed', 'error_code' => 'queue_unavailable',
                    'error_message' => self::QueueUnavailable, 'finished_at' => now(),
                ]);
            }
        }

        return $job;
    }

    private function dispatch(AiJob $job, bool $atomic): void
    {
        if ($job->generation_parts !== null) {
            $this->generation->dispatch($job, $atomic);

            return;
        }

        $work = new ProcessAiJob($job->id);
        Bus::dispatch($atomic ? $work->beforeCommit() : $work);
    }

    public function cancel(AiJob $job, User $actor): void
    {
        DB::transaction(function () use ($job, $actor): void {
            $locked = AiJob::query()->lockForUpdate()->findOrFail($job->id);
            Gate::forUser($actor)->authorize('view', $locked);

            if (! in_array($locked->status, ['queued', 'processing'], true)) {
                throw ValidationException::withMessages(['ai' => 'Permintaan ini sudah selesai diproses.']);
            }

            $parts = $locked->generation_parts;
            foreach ($parts ?? [] as $index => $part) {
                if ($part['status'] === 'queued') {
                    $parts[$index]['status'] = 'cancelled';
                }
            }

            $locked->update(['status' => 'cancelled', 'finished_at' => now(), 'generation_parts' => $parts]);
        }, attempts: 3);
    }

    public function retry(AiJob $job, User $actor): void
    {
        $this->generation->retry($job, $actor, QueueConnection::sharesApplicationTransaction());
    }

    /**
     * @param  array<string, mixed>|null  $configuration
     * @return array{organization: array{jobs: int, limit: int}, user: array{jobs: int, limit: int, input_tokens: int, output_tokens: int}}
     */
    public function usage(Organization $organization, User $actor, #[SensitiveParameter] ?array $configuration = null): array
    {
        $configuration ??= $this->settings->get(AiSettings::Assistant);
        $today = now()->startOfDay();
        $jobs = $organization->aiJobs()->where('created_at', '>=', $today)->where('created_at', '<', $today->copy()->addDay());
        $organizationJobs = (clone $jobs)->count();
        $personal = $jobs->where('user_id', $actor->id)->selectRaw(
            'count(*) as total_jobs, coalesce(sum(input_tokens), 0) as input_usage, coalesce(sum(output_tokens), 0) as output_usage',
        )->first();

        return [
            'organization' => ['jobs' => $organizationJobs, 'limit' => max(0, (int) $configuration['daily_organization_jobs'])],
            'user' => [
                'jobs' => (int) $personal?->getAttribute('total_jobs'), 'limit' => max(0, (int) $configuration['daily_user_jobs']),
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

            $context['subject'] = $this->prompt->redact($subject->name, 255);
            $payload = ['subject_id' => $subject->id];
            foreach ($input['mark_rules'] ?? [] as $difficulty => $levels) {
                foreach ($levels as $bloomLevel => $mark) {
                    if ($mark !== null) {
                        $payload['mark_rules'][$difficulty][$bloomLevel] = (string) $mark;
                    }
                }
            }

            if (isset($input['composition'])) {
                return [
                    ...$payload,
                    'context' => $context,
                    'composition' => array_map(fn (array $row): array => [
                        'question_type' => $row['question_type'],
                        'difficulty' => $row['difficulty'],
                        'cognitive_level' => $row['cognitive_level'],
                        'count' => (int) $row['count'],
                        ...(isset($row['option_count']) ? ['option_count' => (int) $row['option_count']] : []),
                    ], $input['composition']),
                ];
            }

            return [...$payload, 'context' => [
                ...$context, 'question_type' => $input['question_type'], 'count' => (int) $input['count'],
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
