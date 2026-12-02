<?php

namespace App\Http\Controllers\Organizations;

use App\Actions\Ai\AiGeneration;
use App\Actions\Ai\ManageAiJobs;
use App\Actions\Ai\Providers\AiProviders;
use App\Actions\Ai\WriteAiQuestionsRtf;
use App\Actions\DocumentImport\ParseDocument;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\StoreAiJobRequest;
use App\Models\AiJob;
use App\Models\AiTask;
use App\Models\Organization;
use App\Models\Question;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AiJobController extends Controller
{
    public function index(Request $request, Organization $organization, ManageAiJobs $jobs, AiProviders $providers): Response
    {
        Gate::authorize('create', [Question::class, $organization]);
        $sourceId = $request->validate(['question' => ['nullable', 'ulid']])['question'] ?? null;
        $source = $sourceId === null ? null : $organization->questions()->findOrFail($sourceId);

        if ($source !== null) {
            Gate::authorize('view', $source);
        }

        return Inertia::render('organizations/ai/index', [
            'source' => $source?->only(['id', 'name', 'question_type', 'version']),
            'provider' => $providers->configured(),
            'idempotencyKey' => (string) Str::uuid(),
            'maxQuestions' => AiGeneration::MaxQuestions,
            'subjects' => $source === null ? $organization->subjects()->where('is_active', true)->orderBy('name')->get(['id', 'name']) : [],
            'usage' => $jobs->usage($organization, $request->user()),
            'jobs' => $organization->aiJobs()->where('user_id', $request->user()->id)
                ->latest()->orderByDesc('id')->paginate(12, ['id', 'task', 'status', 'created_at']),
        ]);
    }

    public function store(StoreAiJobRequest $request, Organization $organization, ManageAiJobs $jobs): RedirectResponse
    {
        $job = $jobs->start($organization, $request->user(), $request->validated());

        return to_route('organizations.ai.show', [$organization, $job]);
    }

    public function show(Request $request, Organization $organization, AiJob $aiJob, ParseDocument $text, AiGeneration $generation): Response
    {
        Gate::authorize('view', $aiJob);
        $output = $aiJob->output_payload ?? [];
        $report = $output['report'] ?? null;
        $role = $organization->roleOf($request->user());
        $composition = isset($aiJob->input_payload['composition']) ? array_values($aiJob->input_payload['composition']) : null;
        $parts = $aiJob->generation_parts ?? [];

        if ($report !== null && $report['similar'] !== [] && $role !== null) {
            $visible = $organization->questions()->getQuery()->visibleTo($request->user(), $role)
                ->whereKey(array_column($report['similar'], 'id'))->pluck('id')->all();
            $report['similar'] = array_values(array_filter($report['similar'], fn (array $match): bool => in_array($match['id'], $visible, true)));
        }

        return Inertia::render('organizations/ai/show', [
            'job' => [
                ...$aiJob->only(['id', 'task', 'status', 'provider', 'model', 'source_version', 'input_tokens', 'output_tokens', 'latency_ms', 'error_message']),
                'source' => $aiJob->question?->only(['id', 'name', 'version']),
                'progress' => $composition === null ? null : [
                    'total' => array_sum(array_column($parts, 'count')),
                    'rows' => array_map(function (array $row, int $index) use ($parts): array {
                        $group = array_filter($parts, fn (array $part): bool => $part['row'] === $index);
                        $completed = array_filter($group, fn (array $part): bool => $part['status'] === 'completed');
                        $failed = array_filter($group, fn (array $part): bool => $part['status'] === 'failed');

                        return [
                            ...$row,
                            'completed' => array_sum(array_column($completed, 'count')),
                            'failed' => array_sum(array_column($failed, 'count')),
                            'errors' => array_values(array_unique(array_column($failed, 'error'))),
                        ];
                    }, $composition, array_keys($composition)),
                    'can_retry' => $generation->canRetry($aiJob),
                ],
                'candidates' => array_map(fn (array $candidate, int $index): array => [
                    'index' => $index,
                    'name' => $candidate['draft']['name'],
                    'question_type' => $candidate['draft']['question_type'],
                    'difficulty' => $candidate['draft']['difficulty'],
                    'bloom_level' => $candidate['draft']['bloom_level'],
                    'default_mark' => $candidate['draft']['default_mark'] ?? null,
                    'prompt' => mb_substr($text->plain($candidate['draft']['content_json'] ?? ['type' => 'doc']), 0, 500),
                    'warnings' => $candidate['warnings'],
                    'errors' => array_values($candidate['errors']),
                    'question_id' => $aiJob->accepted[$index] ?? null,
                ], $output['candidates'] ?? [], array_keys($output['candidates'] ?? [])),
                'rationale' => $output['rationale'] ?? null,
                'warnings' => $output['warnings'] ?? [],
                'report' => $report,
            ],
        ]);
    }

    public function cancel(Request $request, Organization $organization, AiJob $aiJob, ManageAiJobs $jobs): RedirectResponse
    {
        $jobs->cancel($aiJob, $request->user());

        return back();
    }

    public function downloadRtf(Organization $organization, AiJob $aiJob, WriteAiQuestionsRtf $writer): StreamedResponse
    {
        Gate::authorize('view', $aiJob);
        $candidates = $aiJob->output_payload['candidates'] ?? [];
        abort_unless($aiJob->task === AiTask::Generate && $aiJob->status !== 'expired' && $candidates !== [], 404);

        $document = $writer->render($candidates);

        return response()->streamDownload(function () use ($document): void {
            echo $document;
        }, "soal-ai-{$aiJob->id}.rtf", [
            'Content-Type' => 'application/rtf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function retry(Request $request, Organization $organization, AiJob $aiJob, ManageAiJobs $jobs): RedirectResponse
    {
        Gate::authorize('view', $aiJob);
        $jobs->retry($aiJob, $request->user());

        return to_route('organizations.ai.show', [$organization, $aiJob]);
    }
}
