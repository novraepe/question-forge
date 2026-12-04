<?php

namespace App\Http\Controllers\Organizations;

use App\Actions\Ai\AiCandidateAnswers;
use App\Actions\Ai\AiConnectionCatalog;
use App\Actions\Ai\AiGeneration;
use App\Actions\Ai\AiGenerationMarks;
use App\Actions\Ai\AiGenerationTopics;
use App\Actions\Ai\ExtractAiReference;
use App\Actions\Ai\ManageAiJobs;
use App\Actions\Ai\WriteAiQuestionsRtf;
use App\Actions\Ai\WriteAiTemplateDocument;
use App\Actions\DocumentImport\InvalidImportDocument;
use App\Actions\DocumentImport\ParseDocument;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\PreviewAiReferenceRequest;
use App\Http\Requests\Organizations\StoreAiJobRequest;
use App\Models\AiJob;
use App\Models\AiTask;
use App\Models\Organization;
use App\Models\Question;
use App\Models\QuestionType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AiJobController extends Controller
{
    public function index(Request $request, Organization $organization, ManageAiJobs $jobs, AiConnectionCatalog $catalog): Response
    {
        Gate::authorize('create', [Question::class, $organization]);
        $query = $request->validate([
            'question' => ['nullable', 'ulid', 'prohibits:duplicate'],
            'duplicate' => ['nullable', 'ulid'],
        ]);
        $sourceId = $query['question'] ?? null;
        $source = $sourceId === null ? null : $organization->questions()->findOrFail($sourceId);

        if ($source !== null) {
            Gate::authorize('view', $source);
        }

        $models = $catalog->choices();

        return Inertia::render('organizations/ai/index', [
            'source' => $source?->only(['id', 'name', 'question_type', 'version']),
            'provider' => $models['default'],
            'modelOptions' => $source === null ? $models['options'] : [],
            'duplicateInput' => isset($query['duplicate'])
                ? $jobs->duplicateFields($organization->aiJobs()->whereKey($query['duplicate'])->firstOrFail(), $request->user())
                : null,
            'idempotencyKey' => (string) Str::uuid(),
            'maxQuestions' => AiGeneration::MaxQuestions,
            'markDefaults' => ['total' => AiGenerationMarks::Total, 'weights' => AiGenerationMarks::DefaultWeights],
            'topicLimits' => [
                'maxTopics' => AiGenerationTopics::MaxTopics,
                'maxReferences' => AiGenerationTopics::MaxReferences,
                'maxReferenceCharacters' => AiGenerationTopics::MaxReferenceCharacters,
                'maxUploadBytes' => min(ExtractAiReference::MaxUploadMb * 1024 * 1024, UploadedFile::getMaxFilesize()),
            ],
            'subjects' => $source === null ? $organization->subjects()->where('is_active', true)->orderBy('name')->get(['id', 'name']) : [],
            'usage' => $jobs->usage($organization, $request->user()),
            'jobs' => $organization->aiJobs()->where('user_id', $request->user()->id)
                ->latest()->orderByDesc('id')
                ->paginate(12, ['id', 'task', 'status', 'created_at', 'provider', 'model', 'input_payload', 'output_payload', 'generation_parts'])
                ->through(fn (AiJob $job): array => [
                    ...$job->only(['id', 'task', 'status', 'created_at', 'provider', 'model']),
                    'status' => $job->task === AiTask::Generate && $job->status === 'completed' && ! $job->generationReady()
                        ? 'completed_with_warnings' : $job->status,
                    'duplicate_model' => $job->task === AiTask::Generate && $job->status !== 'expired'
                        && isset($job->input_payload['context'], $job->input_payload['subject_id']) && $job->generationCount() > 0
                        ? ($job->input_payload['ai_connection'] ?? AiConnectionCatalog::Legacy)
                        : null,
                    'duplicate_key' => (string) Str::uuid(),
                ]),
        ]);
    }

    public function previewReference(PreviewAiReferenceRequest $request, Organization $organization, ExtractAiReference $extract): JsonResponse
    {
        $document = $request->file('document');
        abort_unless($document instanceof UploadedFile, 422);

        try {
            return response()->json($extract->preview($document), headers: ['Cache-Control' => 'no-store, private']);
        } catch (InvalidImportDocument $error) {
            throw ValidationException::withMessages(['document' => $error->getMessage()]);
        }
    }

    public function store(StoreAiJobRequest $request, Organization $organization, ManageAiJobs $jobs): RedirectResponse
    {
        $job = $jobs->start($organization, $request->user(), $request->validated());

        return to_route('organizations.ai.show', [$organization, $job]);
    }

    public function duplicate(Request $request, Organization $organization, AiJob $aiJob, ManageAiJobs $jobs): RedirectResponse
    {
        Gate::authorize('view', $aiJob);
        abort_unless($aiJob->task === AiTask::Generate, 404);
        $input = $request->validate([
            'ai_connection_id' => ['required', 'string', 'regex:/\A(?:legacy|[0-7][0-9a-hjkmnp-tv-z]{25})\z/'],
            'ai_model' => ['required', 'string', 'max:255'],
            'idempotency_key' => ['required', 'uuid'],
            'consent' => ['accepted'],
        ]);
        $job = $jobs->start($organization, $request->user(), ['task' => AiTask::Generate->value, ...$input], $aiJob);

        return to_route('organizations.ai.show', [$organization, $job]);
    }

    public function show(Request $request, Organization $organization, AiJob $aiJob, ParseDocument $text, AiGeneration $generation, AiCandidateAnswers $answers, WriteAiTemplateDocument $templates): Response
    {
        Gate::authorize('view', $aiJob);
        $output = $aiJob->output_payload ?? [];
        $candidates = $output['candidates'] ?? [];
        $exportable = count($templates->eligibleDrafts($aiJob));
        $report = $output['report'] ?? null;
        $role = $organization->roleOf($request->user());
        $input = $aiJob->input_payload;
        $packageReady = $aiJob->generationReady();
        $markTotal = $input['mark_total'] ?? null;
        $composition = isset($input['composition']) ? array_values($input['composition']) : null;
        $topics = $input['topics'] ?? [];
        $parts = $aiJob->generation_parts ?? [];
        $failedSlots = array_filter($parts, fn (array $part): bool => $part['status'] === 'failed');
        usort($failedSlots, fn (array $first, array $second): int => $first['offset'] <=> $second['offset']);
        $candidateTopics = [];
        if ($topics !== []) {
            foreach ($parts as $part) {
                $topicId = $composition[$part['row']]['topic_id'];
                for ($i = $part['offset']; $i < $part['offset'] + $part['count']; $i++) {
                    $candidateTopics[$i] = $topics[$topicId]['name'];
                }
            }
        }

        if ($report !== null && $report['similar'] !== [] && $role !== null) {
            $visible = $organization->questions()->getQuery()->visibleTo($request->user(), $role)
                ->whereKey(array_column($report['similar'], 'id'))->pluck('id')->all();
            $report['similar'] = array_values(array_filter($report['similar'], fn (array $match): bool => in_array($match['id'], $visible, true)));
        }

        return Inertia::render('organizations/ai/show', [
            'job' => [
                ...$aiJob->only(['id', 'task', 'status', 'provider', 'model', 'source_version', 'input_tokens', 'output_tokens', 'latency_ms', 'error_message']),
                'source' => $aiJob->question?->only(['id', 'name', 'version']),
                'connection_name' => $input['ai_connection_name'] ?? null,
                'can_retry' => $generation->canRetry($aiJob),
                'can_repair' => $generation->canRepair($aiJob),
                'package_ready' => $packageReady,
                'mark_total' => $markTotal,
                'valid_count' => $aiJob->validGenerationCount(),
                'requested_count' => $aiJob->generationCount(),
                'failed_slots' => array_map(
                    fn (array $part): array => ['first' => $part['offset'] + 1, 'last' => $part['offset'] + $part['count'], 'message' => $part['error'] ?? null],
                    $failedSlots,
                ),
                'template_export' => $exportable > 0
                    ? ['included' => $exportable, 'skipped' => 0]
                    : null,
                'progress' => $composition === null ? null : [
                    'total' => array_sum(array_column($parts, 'count')),
                    'rows' => array_map(function (array $row, int $index) use ($parts, $topics): array {
                        $group = array_filter($parts, fn (array $part): bool => $part['row'] === $index);
                        $completed = array_filter($group, fn (array $part): bool => $part['status'] === 'completed');
                        $failed = array_filter($group, fn (array $part): bool => $part['status'] === 'failed');

                        return [
                            ...$row,
                            'topic' => $topics[$row['topic_id'] ?? null]['name'] ?? null,
                            'completed' => array_sum(array_column($completed, 'count')),
                            'failed' => array_sum(array_column($failed, 'count')),
                            'errors' => array_values(array_unique(array_column($failed, 'error'))),
                        ];
                    }, $composition, array_keys($composition)),
                ],
                'candidates' => array_map(fn (array $candidate, int $index): array => [
                    'index' => $index,
                    'name' => $candidate['draft']['name'],
                    'topic' => $candidateTopics[$index] ?? null,
                    'question_type' => $candidate['draft']['question_type'],
                    'difficulty' => $candidate['draft']['difficulty'],
                    'bloom_level' => $candidate['draft']['bloom_level'],
                    'default_mark' => $markTotal === null || $packageReady ? ($candidate['draft']['default_mark'] ?? null) : null,
                    'prompt' => mb_substr($text->plain($candidate['draft']['content_json'] ?? ['type' => 'doc']), 0, 500),
                    'answer_summary' => $answers->summarize(QuestionType::from($candidate['draft']['question_type']), $candidate['draft'], $candidate['errors']),
                    'warnings' => $candidate['warnings'],
                    'errors' => array_values($candidate['errors']),
                    'question_id' => $aiJob->accepted[$index] ?? null,
                ], $candidates, array_keys($candidates)),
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
        abort_unless($aiJob->generationReady(), 404);

        $document = $writer->render($candidates);

        return response()->streamDownload(function () use ($document): void {
            echo $document;
        }, "soal-ai-{$aiJob->id}.rtf", [
            'Content-Type' => 'application/rtf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function downloadTemplate(Organization $organization, AiJob $aiJob, string $format, WriteAiTemplateDocument $writer): StreamedResponse
    {
        Gate::authorize('view', $aiJob);
        $drafts = $writer->eligibleDrafts($aiJob);
        abort_if($drafts === [], 404);

        $document = $writer->render($drafts, $format);

        return response()->streamDownload(function () use ($document): void {
            echo $document;
        }, "soal-ai-template-{$aiJob->id}.{$format}", [
            'Content-Type' => $format === 'rtf' ? 'application/rtf' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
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
