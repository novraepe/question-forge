<?php

namespace App\Http\Controllers\Organizations;

use App\Actions\QuestionEditor\PrepareQuestion;
use App\Actions\QuestionEditor\SaveQuestion;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\SaveQuestionRequest;
use App\Models\Organization;
use App\Models\OrganizationRole;
use App\Models\Question;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class QuestionController extends Controller
{
    public function index(Request $request, Organization $organization): Response
    {
        Gate::authorize('create', [Question::class, $organization]);

        $query = $organization->questions()->where('status', 'draft');

        if ($organization->roleOf($request->user()) !== OrganizationRole::Administrator) {
            $query->where('created_by', $request->user()->id);
        }

        return Inertia::render('organizations/questions/index', [
            'questions' => $query->latest('updated_at')->orderByDesc('id')->paginate(15, ['id', 'name', 'question_type']),
        ]);
    }

    public function create(Organization $organization): Response
    {
        Gate::authorize('create', [Question::class, $organization]);

        return $this->editor($organization);
    }

    public function edit(Organization $organization, Question $question): Response
    {
        Gate::authorize('update', $question);

        return $this->editor($organization, $question);
    }

    public function store(SaveQuestionRequest $request, Organization $organization, SaveQuestion $saveQuestion): RedirectResponse
    {
        $question = $saveQuestion->handle($organization, $request->user(), $request->validated());

        return $this->saved($organization, $question);
    }

    public function update(SaveQuestionRequest $request, Organization $organization, Question $question, SaveQuestion $saveQuestion): RedirectResponse
    {
        $question = $saveQuestion->handle($organization, $request->user(), $request->validated(), $question);

        return $this->saved($organization, $question);
    }

    public function preview(SaveQuestionRequest $request, Organization $organization, PrepareQuestion $prepareQuestion, ?Question $question = null): JsonResponse
    {
        $prepared = $prepareQuestion->handle($organization, $request->user(), $request->validated(), $question);

        return response()->json([
            ...$prepared['attributes'],
            'answers' => $prepared['answers'],
        ]);
    }

    private function editor(Organization $organization, ?Question $question = null): Response
    {
        return Inertia::render('organizations/questions/editor', [
            'question' => $question === null ? null : [
                ...$question->only([
                    'id', 'version', 'name', 'question_type', 'subject_id', 'category_id',
                    'content_json', 'general_feedback_json', 'default_mark', 'penalty', 'difficulty', 'bloom_level',
                ]),
                'config' => $question->config_json,
                'answers' => $question->answers()->get(['answer_text', 'answer_json', 'fraction', 'feedback_json'])
                    ->map(fn ($answer): array => [
                        'answer_text' => $question->question_type->isMultipleChoice() ? '' : $answer->answer_text,
                        'answer_json' => $answer->answer_json,
                        'fraction' => (string) $answer->fraction,
                        'feedback_json' => $answer->feedback_json,
                    ]),
            ],
            'subjects' => $organization->subjects()->orderBy('name')->get(['id', 'name', 'is_active']),
            'categories' => $organization->categories()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'parent_id', 'is_active']),
        ]);
    }

    private function saved(Organization $organization, Question $question): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draf soal disimpan.']);

        return to_route('organizations.questions.edit', [$organization, $question]);
    }
}
