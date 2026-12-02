<?php

namespace App\Actions\Ai;

use App\Actions\Ai\Providers\ProviderFailure;
use App\Actions\Ai\Providers\ProviderOutput;
use App\Jobs\ProcessAiGenerationPart;
use App\Models\AiJob;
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

    public function __construct(private RunAiJob $runner, private AiOutput $output, private AiCandidates $candidates) {}

    /** @param list<array{question_type: string, difficulty: string, cognitive_level: string, count: int}> $composition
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

    public function dispatch(AiJob $job, bool $atomic): void
    {
        foreach ($job->generation_parts ?? [] as $index => $part) {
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
        return in_array($job->status, ['completed_with_warnings', 'failed'], true)
            && $job->input_payload !== null
            && collect($job->generation_parts)->contains(fn (array $part): bool => $part['status'] === 'failed' && $part['round'] === 0);
    }

    public function retry(AiJob $job, User $actor, bool $atomic): void
    {
        $queued = DB::transaction(function () use ($job, $actor, $atomic): AiJob {
            $locked = AiJob::query()->lockForUpdate()->findOrFail($job->id);
            Gate::forUser($actor)->authorize('view', $locked);

            if (! $this->canRetry($locked)) {
                throw ValidationException::withMessages(['ai' => 'Bagian yang gagal sudah dicoba ulang atau tidak tersedia.']);
            }

            $parts = $locked->generation_parts ?? [];
            foreach ($parts as &$part) {
                if ($part['status'] === 'failed' && $part['round'] === 0) {
                    $part['status'] = 'queued';
                    $part['round'] = 1;
                    unset($part['error']);
                }
            }
            unset($part);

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

        if (! $atomic) {
            $this->dispatch($queued, false);
        }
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
        if ($payload === null || $job->prompt_version !== AiPrompt::CompositionVersion) {
            throw new ProviderFailure('input_unavailable', 'Data atau versi prompt sudah tidak tersedia.');
        }

        $part = $job->generation_parts[$index];
        $row = $payload['composition'][$part['row']];
        $context = [
            ...$payload['context'], ...$row,
            'count' => $part['count'], 'first_question_number' => $part['offset'] + 1,
            'allowed_bloom_levels' => AiOutput::CognitiveLevels[$row['cognitive_level']],
        ];
        $schema = $this->output->schema($job->task, $row);
        $result = $this->runner->complete($job, $context, $schema);

        try {
            $decoded = $this->output->decode($result->text, $schema);
            $normalized = $this->candidates->normalize($job, $actor, $decoded, $context);
        } catch (ProviderFailure $error) {
            $this->fail($id, $index, $round, $error->getMessage(), $result);

            return;
        }

        $this->finish($id, $index, $round, $normalized['candidates'], null, $result, $actor);
    }

    public function fail(string $id, int $index, int $round, string $message, ?ProviderOutput $usage = null): void
    {
        $this->finish($id, $index, $round, [], $message, $usage);
        Log::warning('ai_assistant.generation_part_failed', ['job_id' => $id, 'part' => $index]);
    }

    /** @param array{round: int, status: string, ...}|null $part */
    private function isPending(?array $part, int $round): bool
    {
        return $part !== null && $part['round'] === $round && in_array($part['status'], ['queued', 'processing'], true);
    }

    /** @param list<array{draft: array<string, mixed>, warnings: list<string>, errors: array<string, string>}> $candidates */
    private function finish(string $id, int $index, int $round, array $candidates, ?string $error, ?ProviderOutput $usage, ?User $actor = null): void
    {
        DB::transaction(function () use ($id, $index, $round, $candidates, $error, $usage, $actor): void {
            $job = AiJob::query()->lockForUpdate()->find($id);
            $parts = $job->generation_parts ?? [];
            if ($job === null || ! $this->isPending($parts[$index] ?? null, $round)) {
                return;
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

                return;
            }

            if ($actor !== null && ! Gate::forUser($actor)->allows('view', $job)) {
                $error = 'Akses ke permintaan AI telah dicabut.';
            }

            $updates = ['status' => 'processing', ...$metrics];
            $stored = $job->output_payload['candidates'] ?? [];
            if ($error === null) {
                foreach ($candidates as $position => $candidate) {
                    $stored[$parts[$index]['offset'] + $position] = $candidate;
                }
                ksort($stored, SORT_NUMERIC);
                $updates['output_payload'] = ['candidates' => $stored];
            } else {
                $parts[$index]['error'] = $error;
            }

            $parts[$index]['status'] = $error === null ? 'completed' : 'failed';
            $statuses = array_column($parts, 'status');
            if (array_intersect($statuses, ['queued', 'processing']) === []) {
                $failed = in_array('failed', $statuses, true);
                $updates['status'] = $failed ? ($stored === [] ? 'failed' : 'completed_with_warnings') : 'completed';
                $updates['finished_at'] = now();
            }

            $job->update(['generation_parts' => $parts, ...$updates]);
        }, attempts: 3);
    }
}
