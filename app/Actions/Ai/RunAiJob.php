<?php

namespace App\Actions\Ai;

use App\Actions\Ai\Providers\AiProviders;
use App\Actions\Ai\Providers\ProviderFailure;
use App\Actions\Ai\Providers\ProviderOutput;
use App\Models\AiJob;
use App\Models\AiTask;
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
            $record = AiJob::query()->whereNull('generation_parts')->lockForUpdate()->find($id);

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
        AiJob::query()->whereKey($id)->whereNull('generation_parts')->whereIn('status', ['processing', 'cancelled'])->update($usage);
        $normalized = $this->candidates->normalize($job, $actor, $this->output->decode($result->text, $schema));

        $status = DB::transaction(function () use ($id, $actor, $normalized): string {
            $record = AiJob::query()->lockForUpdate()->findOrFail($id);

            if ($record->status !== 'processing' || $record->generation_parts !== null) {
                return $record->status;
            }

            if (! Gate::forUser($actor)->allows('view', $record)) {
                throw new ProviderFailure('access_revoked', 'Akses ke permintaan atau soal sumber telah dicabut.');
            }

            $status = $record->task === AiTask::Generate
                && array_any($normalized['candidates'], fn (array $candidate): bool => $candidate['errors'] !== [])
                ? 'completed_with_warnings' : 'completed';
            $record->update(['output_payload' => $normalized, 'status' => $status, 'finished_at' => now()]);

            return $status;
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
        $scoped = $job->prompt_version === AiPrompt::TopicCompositionVersion;
        $composition = $scoped || $job->prompt_version === AiPrompt::CompositionVersion;
        $destination = $job->input_payload['ai_destination'] ?? null;
        $referenceRequired = isset($schema['properties']['questions']['items']['properties']['reference_status']);
        $instructions = $this->prompt->instructions($job->task, $composition, $scoped, $referenceRequired);
        if (isset($job->input_payload['mark_total'])) {
            $instructions .= "\nSet default_mark to 1. The application assigns final marks.";
        }
        if (! $scoped && $referenceRequired) {
            $instructions .= "\nUse the supplied reference for factual content and the answer key. Set reference_status to supported only when the material supports both. Otherwise use insufficient.";
        }
        if (isset($context['validation_feedback'])) {
            $instructions .= "\nThe supplied validation_feedback describes the earlier validation failure. Generate a replacement that satisfies the same requirements.";
        }

        return $this->providers->resolve($job->provider, $job->model, $destination,
            serverOnly: $destination === null, connectionId: $job->input_payload['ai_connection'] ?? null)->complete(
                'questionforge_'.$job->task->value.($scoped ? '_v3' : ($composition ? '_v2' : '_v1')),
                $instructions,
                json_encode($context, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                $schema,
                5000,
            );
    }
}
