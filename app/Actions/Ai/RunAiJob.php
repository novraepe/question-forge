<?php

namespace App\Actions\Ai;

use App\Actions\Ai\Providers\AiProviders;
use App\Actions\Ai\Providers\ProviderFailure;
use App\Actions\Ai\Providers\ProviderOutput;
use App\Models\AiJob;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class RunAiJob
{
    public function __construct(
        private AiProviders $providers,
        private AiPrompt $prompt,
        private AiOutput $output,
        private AiCandidates $candidates,
    ) {}

    public function handle(string $id): void
    {
        $job = DB::transaction(function () use ($id): ?AiJob {
            $record = AiJob::query()->lockForUpdate()->find($id);

            if ($record === null || ! in_array($record->status, ['queued', 'processing'], true)) {
                return null;
            }

            $record->update(['status' => 'processing']);

            return $record;
        });

        if ($job === null) {
            return;
        }

        $actor = $job->user_id === null ? null : User::query()->find($job->user_id);
        if ($actor === null || ! Gate::forUser($actor)->allows('view', $job)) {
            throw new ProviderFailure('access_revoked', 'Akses ke permintaan atau soal sumber telah dicabut.');
        }
        if ($job->input_payload === null || $job->prompt_version !== AiPrompt::Version) {
            throw new ProviderFailure('input_unavailable', 'Data atau versi prompt sudah tidak tersedia. Buat permintaan baru.');
        }

        $schema = $this->output->schema($job->task);
        $result = $this->complete($job, $job->input_payload['context'], $schema);

        $usage = ['input_tokens' => $result->inputTokens, 'output_tokens' => $result->outputTokens, 'latency_ms' => $result->latencyMs];
        AiJob::query()->whereKey($id)->whereIn('status', ['processing', 'cancelled'])->update($usage);
        $normalized = $this->candidates->normalize($job, $actor, $this->output->decode($result->text, $schema));

        $status = DB::transaction(function () use ($id, $actor, $normalized): string {
            $record = AiJob::query()->lockForUpdate()->findOrFail($id);

            if ($record->status !== 'processing') {
                return $record->status;
            }

            if (! Gate::forUser($actor)->allows('view', $record)) {
                throw new ProviderFailure('access_revoked', 'Akses ke permintaan atau soal sumber telah dicabut.');
            }

            $record->update(['output_payload' => $normalized, 'status' => 'completed', 'finished_at' => now()]);

            return 'completed';
        });

        Log::info('ai_assistant.response', [
            'job_id' => $id, 'organization_id' => $job->organization_id, 'user_id' => $actor->id,
            'status' => $status, 'provider' => $job->provider,
            'task' => $job->task->value, 'model' => $job->model, ...$usage,
        ]);
    }

    /** @param array<string, mixed> $context
     * @param  array<string, mixed>  $schema
     */
    public function complete(AiJob $job, array $context, array $schema): ProviderOutput
    {
        $composition = $job->prompt_version === AiPrompt::CompositionVersion;
        $destination = $job->input_payload['ai_destination'] ?? null;

        return $this->providers->resolve($job->provider, $job->model, $destination, serverOnly: $destination === null)->complete(
            'questionforge_'.$job->task->value.($composition ? '_v2' : '_v1'),
            $this->prompt->instructions($job->task, $composition),
            json_encode($context, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            $schema,
            5000,
        );
    }
}
