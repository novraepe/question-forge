<?php

namespace App\Actions\Ai;

use App\Actions\Ai\Providers\AnthropicProvider;
use App\Actions\Ai\Providers\ProviderFailure;
use App\Actions\Ai\Providers\ProviderOutput;
use App\Jobs\ProcessAiGenerationPart;
use App\Jobs\QueueConnection;
use App\Models\AiJob;
use App\Models\AiTask;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class AiGeneration
{
    public const int MaxQuestions = 40;

    private const int PartSize = 5;

    public function __construct(private RunAiJob $runner, private AiOutput $output, private AiCandidates $candidates, private AiGenerationTopics $topics) {}

    /** @param list<array{count: int, ...}> $composition
     * @return list<array{row: int, offset: int, count: int, status: string, round: int}>
     */
    public function parts(array $composition): array
    {
        $parts = [];
        $offset = 0;

        foreach ($composition as $index => $row) {
            for ($remaining = $row['count']; $remaining > 0; $remaining -= self::PartSize) {
                $count = min(self::PartSize, $remaining);
                $parts[] = ['row' => $index, 'offset' => $offset, 'count' => $count, 'status' => 'queued', 'round' => 0];
                $offset += $count;
            }
        }

        return $parts;
    }

    /** @param list<int>|null $partIndexes */
    public function dispatch(AiJob $job, bool $atomic, ?array $partIndexes = null): void
    {
        $parts = $job->generation_parts ?? [];
        foreach ($partIndexes ?? array_keys($parts) as $index) {
            $part = $parts[$index];
            if ($part['status'] !== 'queued') {
                continue;
            }

            try {
                $work = new ProcessAiGenerationPart($job->id, $index, $part['round']);
                Bus::dispatch($atomic ? $work->beforeCommit() : $work);
            } catch (Throwable $error) {
                if ($atomic) {
                    throw $error;
                }

                $this->fail($job->id, $index, $part['round'], 'Antrean AI tidak tersedia.');
            }
        }
    }

    public function canRetry(AiJob $job): bool
    {
        if ($this->canRepair($job)) {
            return true;
        }
        if ($job->task !== AiTask::Generate || $job->input_payload === null
            || ! in_array($job->status, ['completed_with_warnings', 'failed', 'cancelled'], true)) {
            return false;
        }

        return collect($this->partsForRetry($job))->contains(
            fn (array $part): bool => $this->isRetryablePart($part, $job->status === 'cancelled'),
        );
    }

    public function canRepair(AiJob $job): bool
    {
        if ($job->task !== AiTask::Generate || $job->input_payload === null || $job->generationCount() < 1) {
            return false;
        }

        return match ($job->status) {
            'completed' => ! $job->generationReady(),
            'completed_with_warnings' => collect($job->output_payload['candidates'] ?? [])->contains(fn (array $item): bool => $item['errors'] !== []),
            default => false,
        };
    }

    public function retry(AiJob $job, User $actor, bool $atomic): void
    {
        $queued = DB::transaction(function () use ($job, $actor, $atomic): AiJob {
            $locked = AiJob::query()->lockForUpdate()->findOrFail($job->id);
            Gate::forUser($actor)->authorize('view', $locked);

            if (! $this->canRetry($locked)) {
                throw ValidationException::withMessages(['ai' => 'Tidak ada bagian soal yang bisa dilanjutkan atau dicoba ulang.']);
            }

            if ($this->canRepair($locked)) {
                $this->repairStored($locked, $actor);
                if ($atomic) {
                    try {
                        $this->dispatch($locked, true);
                    } catch (Throwable) {
                        throw ValidationException::withMessages(['ai' => 'Antrean AI tidak tersedia. Coba lagi.']);
                    }
                }

                return $locked;
            }

            $parts = $this->partsForRetry($locked);
            foreach ($parts as $index => $part) {
                if (! $this->isRetryablePart($part, $locked->status === 'cancelled')) {
                    continue;
                }

                if ($this->wasTruncated($part)) {
                    $parts = $this->splitPart($parts, $index);

                    continue;
                }

                $parts[$index]['retried_failure'] = $part['status'] === 'failed' || $this->hasRetriedFailure($part);
                $parts[$index]['status'] = 'queued';
                $parts[$index]['round']++;
                unset($parts[$index]['error']);
            }

            $locked->update([
                'generation_parts' => $parts, 'status' => 'queued', 'finished_at' => null,
                'error_code' => null, 'error_message' => null,
            ]);

            if ($atomic) {
                try {
                    $this->dispatch($locked, true);
                } catch (Throwable) {
                    throw ValidationException::withMessages(['ai' => 'Antrean AI tidak tersedia. Coba lagi.']);
                }
            }

            return $locked;
        }, attempts: 3);

        if (! $atomic && $queued->status === 'queued') {
            $this->dispatch($queued, false);
        }
    }

    private function repairStored(AiJob $job, User $actor): void
    {
        $stored = $job->output_payload['candidates'] ?? [];
        $parts = $job->generation_parts ?: [
            ['row' => 0, 'offset' => 0, 'count' => $job->generationCount(), 'status' => 'completed', 'round' => 0],
        ];
        $queued = false;
        foreach ($parts as $index => $part) {
            $repaired = [];
            for ($position = 0; $position < $part['count']; $position++) {
                $slot = $part['offset'] + $position;
                $item = $stored[$slot] ?? null;
                if ($item !== null && $item['errors'] !== []) {
                    $item = $this->candidates->revalidateGenerated($job, $actor, $item);
                    $stored[$slot] = $item;
                }
                if (($item['errors'] ?? null) === []) {
                    $repaired[$position] = $item;
                } else {
                    unset($stored[$slot]);
                }
            }
            if (count($repaired) !== $part['count']) {
                [$parts] = $this->replaceWithSlots($parts, $index, $repaired, [], false);
                $queued = true;
            }
        }
        if (! $queued && isset($job->input_payload['mark_total'])) {
            $stored = AiGenerationMarks::distribute($stored, $job->input_payload['mark_total'], $job->input_payload['mark_rules'] ?? []);
        }
        $job->update([
            'generation_parts' => $parts, 'output_payload' => ['candidates' => $stored],
            'status' => $queued ? 'queued' : 'completed', 'finished_at' => $queued ? null : $job->finished_at,
        ]);
    }

    /** @return list<array{row: int, offset: int, count: int, status: string, round: int, retried_failure?: bool, error?: string}> */
    private function partsForRetry(AiJob $job): array
    {
        if ($job->generation_parts !== null) {
            return $job->generation_parts;
        }

        $count = $job->input_payload['context']['count'] ?? null;
        if ($job->status !== 'cancelled' || $job->prompt_version !== AiPrompt::Version || ! is_int($count) || $count < 1) {
            return [];
        }

        return [['row' => 0, 'offset' => 0, 'count' => $count, 'status' => 'cancelled', 'round' => 0]];
    }

    /** @param array{count: int, status: string, round: int, retried_failure?: bool, error?: string, ...} $part */
    private function isRetryablePart(array $part, bool $resuming): bool
    {
        return match ($part['status']) {
            'failed' => $this->wasTruncated($part) || ! $this->hasRetriedFailure($part),
            'queued', 'processing', 'cancelled' => $resuming,
            default => false,
        };
    }

    /** @param array{round: int, retried_failure?: bool, ...} $part */
    private function hasRetriedFailure(array $part): bool
    {
        return $part['retried_failure'] ?? ($part['round'] > 0);
    }

    /** @param array{count: int, status: string, error?: string, ...} $part */
    private function wasTruncated(array $part): bool
    {
        return $part['status'] === 'failed' && $part['count'] > 1
            && ($part['error'] ?? null) === AnthropicProvider::OutputLimitMessage;
    }

    /**
     * @param  list<array{row: int, offset: int, count: int, status: string, round: int, retried_failure?: bool, error?: string}>  $parts
     * @return list<array{row: int, offset: int, count: int, status: string, round: int, retried_failure?: bool, error?: string}>
     */
    private function splitPart(array $parts, int $index): array
    {
        $part = $parts[$index];
        $firstCount = intdiv($part['count'], 2);
        $part['retried_failure'] = $this->hasRetriedFailure($part);
        $part['status'] = 'queued';
        $part['round']++;
        unset($part['error']);

        // Append the second part so queue messages for other parts keep their indexes.
        $parts[$index] = [...$part, 'count' => $firstCount];
        $parts[] = [...$part, 'offset' => $part['offset'] + $firstCount, 'count' => $part['count'] - $firstCount];

        return $parts;
    }

    private function splitTruncatedPart(string $id, int $index, int $round, User $actor): bool
    {
        $atomic = QueueConnection::sharesApplicationTransaction();
        $queued = DB::transaction(function () use ($id, $index, $round, $actor, $atomic): ?array {
            $locked = AiJob::query()->lockForUpdate()->find($id);
            $parts = $locked->generation_parts ?? [];
            if ($locked === null || $locked->status !== 'processing' || ! $this->isPending($parts[$index] ?? null, $round)) {
                return null;
            }

            if (! Gate::forUser($actor)->allows('view', $locked)) {
                throw new ProviderFailure('access_revoked', 'Akses ke permintaan AI telah dicabut.');
            }

            $partIndexes = [$index, count($parts)];
            $locked->update(['generation_parts' => $this->splitPart($parts, $index)]);
            if ($atomic) {
                $this->dispatch($locked, true, $partIndexes);
            }

            return [$locked, $partIndexes];
        }, attempts: 3);

        if ($queued === null) {
            return false;
        }

        if (! $atomic) {
            [$job, $partIndexes] = $queued;
            $this->dispatch($job, false, $partIndexes);
        }

        return true;
    }

    public function run(string $id, int $index, int $round): void
    {
        $job = DB::transaction(function () use ($id, $index, $round): ?AiJob {
            $record = AiJob::query()->lockForUpdate()->find($id);
            $parts = $record->generation_parts ?? [];
            if ($record === null || ! $this->isPending($parts[$index] ?? null, $round)) {
                return null;
            }

            if ($record->status === 'cancelled') {
                $parts[$index]['status'] = 'cancelled';
                $record->update(['generation_parts' => $parts]);

                return null;
            }

            if (! in_array($record->status, ['queued', 'processing'], true)) {
                return null;
            }

            $parts[$index]['status'] = 'processing';
            $record->update(['generation_parts' => $parts, 'status' => 'processing']);

            return $record;
        }, attempts: 3);

        if ($job === null) {
            return;
        }

        $actor = $job->user_id === null ? null : User::query()->find($job->user_id);
        if ($actor === null || ! Gate::forUser($actor)->allows('view', $job)) {
            throw new ProviderFailure('access_revoked', 'Akses ke permintaan AI telah dicabut.');
        }
        $payload = $job->input_payload;
        $scoped = $job->prompt_version === AiPrompt::TopicCompositionVersion;
        $legacy = $job->prompt_version === AiPrompt::Version && $job->task === AiTask::Generate;
        if ($payload === null || (! $legacy && ! $scoped && $job->prompt_version !== AiPrompt::CompositionVersion)) {
            throw new ProviderFailure('input_unavailable', 'Data atau versi prompt sudah tidak tersedia.');
        }

        $part = $job->generation_parts[$index];
        $row = $legacy ? null : $payload['composition'][$part['row']];
        $scope = [];
        if ($scoped) {
            $scope = $this->topics->context($payload, $row['topic_id']);
            unset($payload['context']['reference'], $row['topic_id']);
        }
        $context = [
            ...$payload['context'], ...($row ?? []), ...$scope,
            'count' => $part['count'], 'first_question_number' => $part['offset'] + 1,
            ...($row === null ? [] : ['allowed_bloom_levels' => AiOutput::CognitiveLevels[$row['cognitive_level']]]),
        ];
        if (isset($part['error'])) {
            $context['validation_feedback'] = $part['error'];
        }
        $schema = $this->output->schema($job->task, $row, ($scope['references'] ?? []) !== [] || filled($context['reference'] ?? null));
        try {
            $result = $this->runner->complete($job, $context, $schema);
        } catch (ProviderFailure $error) {
            if ($error->reason === 'output_truncated' && $part['count'] > 1
                && $this->splitTruncatedPart($id, $index, $round, $actor)) {
                return;
            }

            throw $error;
        }

        $valid = [];
        $invalid = [];
        $reason = null;
        try {
            $items = $this->output->generationItems($result->text, $schema, $part['count']);
        } catch (ProviderFailure $error) {
            $items = [];
            $reason = $error->reason;
            $invalid = array_fill(0, $part['count'], $error->getMessage());
        }
        foreach ($items as $position => $entry) {
            if ($entry['item'] === null) {
                $invalid[$position] = $entry['error'] ?? 'Struktur soal tidak sesuai komposisi.';
                $reason ??= 'invalid_schema';

                continue;
            }
            try {
                $candidate = $this->candidates->normalize($job, $actor, ['questions' => [$entry['item']]], [...$context, 'count' => 1])['candidates'][0];
                if ($candidate['errors'] === []) {
                    $valid[$position] = $candidate;
                } else {
                    $invalid[$position] = implode(' ', array_unique($candidate['errors']));
                }
            } catch (ProviderFailure $error) {
                $invalid[$position] = $error->getMessage();
            }
        }

        $this->finish($id, $index, $round, $valid, null, $result, $actor, $invalid, $reason);
    }

    /**
     * @param  list<array{row: int, offset: int, count: int, status: string, round: int, retried_failure?: bool, validation_retried?: bool, error?: string}>  $parts
     * @param  array<int, array<string, mixed>>  $valid
     * @param  array<int, string>  $invalid
     * @return array{list<array{row: int, offset: int, count: int, status: string, round: int, retried_failure?: bool, validation_retried?: bool, error?: string}>, list<int>}
     */
    private function replaceWithSlots(array $parts, int $index, array $valid, array $invalid, bool $fromValidation): array
    {
        $part = $parts[$index];
        $canRegenerate = ! $fromValidation || ! ($part['validation_retried'] ?? false);
        $queued = [];
        for ($position = 0; $position < $part['count']; $position = $end) {
            $offset = $part['offset'] + $position;
            $completed = isset($valid[$position]);
            $message = $invalid[$position] ?? null;
            $end = $position + 1;
            while ($end < $part['count'] && isset($valid[$end]) === $completed && ($invalid[$end] ?? null) === $message) {
                $end++;
            }
            $slot = [
                ...$part, 'offset' => $offset, 'count' => $end - $position, 'round' => $part['round'] + 1,
                'retried_failure' => $this->hasRetriedFailure($part),
                'validation_retried' => $fromValidation,
                'status' => $completed ? 'completed' : ($canRegenerate ? 'queued' : 'failed'),
            ];
            unset($slot['error']);
            if ($message !== null) {
                $slot['error'] = $message;
            }
            $slotIndex = $position === 0 ? $index : count($parts);
            $parts[$slotIndex] = $slot;
            if ($slot['status'] === 'queued') {
                $queued[] = $slotIndex;
            }
        }

        return [$parts, $queued];
    }

    public function fail(string $id, int $index, int $round, string $message, ?ProviderOutput $usage = null, ?string $reason = null): void
    {
        $this->finish($id, $index, $round, [], $message, $usage, reason: $reason);
        Log::warning('ai_assistant.generation_part_failed', ['job_id' => $id, 'part' => $index]);
    }

    /** @param array{round: int, status: string, ...}|null $part */
    private function isPending(?array $part, int $round): bool
    {
        return $part !== null && $part['round'] === $round && in_array($part['status'], ['queued', 'processing'], true);
    }

    /** @param array<int, array{draft: array<string, mixed>, warnings: list<string>, errors: array<string, string>}> $candidates
     * @param  array<int, string>  $invalid
     */
    private function finish(string $id, int $index, int $round, array $candidates, ?string $error, ?ProviderOutput $usage, ?User $actor = null, array $invalid = [], ?string $reason = null): void
    {
        $atomic = QueueConnection::sharesApplicationTransaction();
        $followUp = DB::transaction(function () use ($id, $index, $round, $candidates, $error, $usage, $actor, $invalid, $atomic, $reason): ?array {
            $job = AiJob::query()->lockForUpdate()->find($id);
            $parts = $job->generation_parts ?? [];
            if ($job === null || ! $this->isPending($parts[$index] ?? null, $round)) {
                return null;
            }

            $metrics = [];
            if ($usage !== null) {
                $metrics = [
                    'input_tokens' => $usage->inputTokens === null ? $job->input_tokens : ($job->input_tokens ?? 0) + $usage->inputTokens,
                    'output_tokens' => $usage->outputTokens === null ? $job->output_tokens : ($job->output_tokens ?? 0) + $usage->outputTokens,
                    'latency_ms' => ($job->latency_ms ?? 0) + $usage->latencyMs,
                ];
            }

            if ($job->status === 'cancelled') {
                $parts[$index]['status'] = 'cancelled';
                $job->update(['generation_parts' => $parts, ...$metrics]);

                return null;
            }

            if ($actor !== null && ! Gate::forUser($actor)->allows('view', $job)) {
                $error = 'Akses ke permintaan AI telah dicabut.';
            }

            $updates = ['status' => 'processing', ...$metrics];
            $stored = $job->output_payload['candidates'] ?? [];
            $queued = [];
            if ($error === null) {
                foreach ($candidates as $position => $candidate) {
                    $stored[$parts[$index]['offset'] + $position] = $candidate;
                }
                ksort($stored, SORT_NUMERIC);
                $updates['output_payload'] = $stored === [] ? null : ['candidates' => $stored];
                if ($invalid !== []) {
                    [$parts, $queued] = $this->replaceWithSlots($parts, $index, $candidates, $invalid, true);
                } else {
                    $parts[$index]['status'] = 'completed';
                    unset($parts[$index]['error']);
                }
            } else {
                $parts[$index]['error'] = $error;
                $parts[$index]['status'] = 'failed';
            }

            $statuses = array_column($parts, 'status');
            if (array_intersect($statuses, ['queued', 'processing']) === []) {
                $failed = in_array('failed', $statuses, true);
                $updates['status'] = $failed ? ($stored === [] ? 'failed' : 'completed_with_warnings') : 'completed';
                $updates['finished_at'] = now();
                if (! $failed && isset($job->input_payload['mark_total'])) {
                    $updates['output_payload'] = ['candidates' => AiGenerationMarks::distribute(
                        $stored, $job->input_payload['mark_total'], $job->input_payload['mark_rules'] ?? [],
                    )];
                }
                if ($updates['status'] === 'failed' && count($parts) === 1) {
                    $updates['error_code'] = $reason;
                }
            }

            $job->update(['generation_parts' => $parts, ...$updates]);
            if ($atomic && $queued !== []) {
                $this->dispatch($job, true, $queued);
            }

            return $queued === [] ? null : [$job, $queued];
        }, attempts: 3);

        if (! $atomic && $followUp !== null) {
            [$job, $indexes] = $followUp;
            $this->dispatch($job, false, $indexes);
        }
    }
}
