<?php

namespace App\Http\Controllers\Organizations;

use App\Actions\Ai\ManageAiJobs;
use App\Actions\Ai\Providers\AiProviders;
use App\Actions\DocumentImport\ParseDocument;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\StoreAiJobRequest;
use App\Models\AiJob;
use App\Models\Organization;
use App\Models\Question;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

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

    public function show(Request $request, Organization $organization, AiJob $aiJob, ParseDocument $text): Response
    {
        Gate::authorize('view', $aiJob);
        $output = $aiJob->output_payload ?? [];
        $report = $output['report'] ?? null;
        $role = $organization->roleOf($request->user());

        if ($report !== null && $report['similar'] !== [] && $role !== null) {
            $visible = $organization->questions()->getQuery()->visibleTo($request->user(), $role)
                ->whereKey(array_column($report['similar'], 'id'))->pluck('id')->all();
            $report['similar'] = array_values(array_filter($report['similar'], fn (array $match): bool => in_array($match['id'], $visible, true)));
        }

        return Inertia::render('organizations/ai/show', [
            'job' => [
                ...$aiJob->only(['id', 'task', 'status', 'provider', 'model', 'source_version', 'input_tokens', 'output_tokens', 'latency_ms', 'error_message']),
                'source' => $aiJob->question?->only(['id', 'name', 'version']),
                'candidates' => array_map(fn (array $candidate, int $index): array => [
                    'index' => $index,
                    'name' => $candidate['draft']['name'],
                    'question_type' => $candidate['draft']['question_type'],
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
}
