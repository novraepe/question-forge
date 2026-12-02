<?php

namespace App\Http\Controllers\Organizations;

use App\Actions\Ai\AiCandidates;
use App\Actions\QuestionEditor\InitialQuestionDraft;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\SaveAiCandidateRequest;
use App\Http\Requests\Organizations\SaveAiCandidatesRequest;
use App\Models\AiJob;
use App\Models\Organization;
use App\Models\QuestionType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AiCandidateController extends Controller
{
    public function edit(Organization $organization, AiJob $aiJob, int $candidate, AiCandidates $candidates, InitialQuestionDraft $initial): Response|RedirectResponse
    {
        Gate::authorize('view', $aiJob);
        $saved = $aiJob->accepted[$candidate] ?? null;

        if ($saved !== null) {
            return to_route('organizations.questions.show', [$organization, $saved]);
        }

        $item = $candidates->find($aiJob, $candidate);
        $draft = $initial->handle($item['draft'], QuestionType::from($item['draft']['question_type']));

        return Inertia::render('organizations/questions/editor', [
            'question' => [...$draft, 'id' => $aiJob->id, 'version' => null],
            'aiCandidate' => [
                'jobId' => $aiJob->id, 'index' => $candidate,
                'warnings' => array_values(array_unique([...$item['warnings'], ...array_values($item['errors'])])),
            ],
            'subjects' => $organization->subjects()->orderBy('name')->get(['id', 'name', 'is_active']),
            'categories' => $organization->categories()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'parent_id', 'is_active']),
        ]);
    }

    public function preview(SaveAiCandidateRequest $request, Organization $organization, AiJob $aiJob, int $candidate, AiCandidates $candidates): JsonResponse
    {
        $candidates->find($aiJob, $candidate);
        $prepared = $candidates->preview($aiJob, $request->user(), $request->validated());

        return response()->json([...$prepared['attributes'], 'answers' => $prepared['answers']]);
    }

    public function store(SaveAiCandidateRequest $request, Organization $organization, AiJob $aiJob, int $candidate, AiCandidates $candidates): RedirectResponse
    {
        $draft = $candidates->accept($organization, $aiJob, $request->user(), $candidate, $request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Hasil AI disimpan sebagai draf.']);

        return to_route('organizations.questions.show', [$organization, $draft]);
    }

    public function bulkDraft(SaveAiCandidatesRequest $request, Organization $organization, AiJob $aiJob, AiCandidates $candidates): RedirectResponse
    {
        $indices = array_values(array_map(intval(...), $request->validated('candidate_indices')));
        $result = $candidates->acceptMany($organization, $aiJob, $request->user(), $indices);
        Inertia::flash('aiBulkDraft', $result);

        return to_route('organizations.ai.show', [$organization, $aiJob]);
    }
}
