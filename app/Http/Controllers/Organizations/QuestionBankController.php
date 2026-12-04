<?php

namespace App\Http\Controllers\Organizations;

use App\Actions\Ai\AiGeneration;
use App\Actions\MoodleExport\ManageMoodleExports;
use App\Actions\MoodleExport\MoodleQuizSettings;
use App\Actions\QuestionBank\DuplicateQuestion;
use App\Actions\QuestionBank\ManageQuestionBank;
use App\Actions\QuestionBank\QuestionBankFilters;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\FilterQuestionsRequest;
use App\Http\Requests\Organizations\QuestionBankActionRequest;
use App\Models\AiTask;
use App\Models\Organization;
use App\Models\OrganizationRole;
use App\Models\Question;
use App\Models\QuestionRevision;
use App\Models\QuestionStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class QuestionBankController extends Controller
{
    public function index(FilterQuestionsRequest $request, Organization $organization, QuestionBankFilters $bankFilters, MoodleQuizSettings $moodle): Response
    {
        $user = $request->user();
        $role = $organization->roleOf($user);
        abort_if($role === null, 404);

        $reviewQueue = $request->routeIs('organizations.reviews.index');
        abort_if($reviewQueue && $role === OrganizationRole::Teacher, 403);

        $filters = array_filter(Arr::except($request->validated(), ['ai_job']), fn ($value): bool => $value !== null);
        $aiJob = $reviewQueue ? null : $request->validated('ai_job');
        $visible = $organization->questions()->getQuery()->visibleTo($user, $role);

        if ($reviewQueue) {
            $visible->whereIn('status', [QuestionStatus::Submitted, QuestionStatus::InReview]);
        }

        if ($aiJob !== null) {
            $job = $organization->aiJobs()->findOrFail(strtolower($aiJob));
            Gate::authorize('view', $job);
            abort_unless($job->task === AiTask::Generate, 404);
            $visible->whereKey(array_values($job->accepted ?? []));
        }

        $query = $bankFilters->apply(clone $visible, $filters);
        $moodleCourses = $reviewQueue ? [] : $moodle->courses($organization, $user);
        $packageQuery = clone $query;

        return Inertia::render('organizations/questions/index', [
            'questions' => $query->with(['subject:id,name', 'category:id,name', 'author:id,name', 'tags:question_tags.id,name'])
                ->paginate($aiJob === null ? 15 : AiGeneration::MaxQuestions, [
                    'id', 'name', 'created_by', 'subject_id', 'category_id', 'question_type',
                    'status', 'difficulty', 'bloom_level', 'default_mark', 'version', 'updated_at',
                ])
                ->through(fn (Question $question): array => [
                    ...$question->only(['id', 'name', 'question_type', 'status', 'difficulty', 'bloom_level', 'default_mark', 'version']),
                    'subject' => $question->subject?->name,
                    'category' => $question->category?->name,
                    'author' => $question->author?->name,
                    'tags' => $question->tags->map->only(['id', 'name']),
                    'updated_at' => $question->updated_at?->toISOString(),
                    'canManage' => ! $reviewQueue && ($role === OrganizationRole::Administrator
                        || ($role === OrganizationRole::Teacher && $question->created_by === $user->id)),
                ]),
            'filters' => (object) $filters,
            'aiJob' => $aiJob,
            'maxExportQuestions' => ManageMoodleExports::MaxQuestions,
            'subjects' => $organization->subjects()->orderBy('name')->get(['id', 'name']),
            'categories' => $organization->categories()->orderBy('name')->get(['id', 'name']),
            'tags' => $organization->tags()->orderBy('name')->get(['id', 'name']),
            'authors' => User::query()->whereIn('id', $visible->reorder()->select('created_by'))
                ->orderBy('name')->get(['id', 'name']),
            'reviewQueue' => $reviewQueue,
            'requiresReview' => $organization->requiresQuestionReview(),
            'moodleCourses' => $moodleCourses,
            'moodleQuizQuestions' => Inertia::optional(function () use ($moodleCourses, $packageQuery): array {
                if ($moodleCourses === []) {
                    return ['questions' => [], 'overLimit' => false];
                }

                $items = $packageQuery->limit(ManageMoodleExports::MaxQuestions + 1)->get(['id', 'name', 'default_mark', 'version']);
                $overLimit = $items->count() > ManageMoodleExports::MaxQuestions;

                return ['questions' => $overLimit ? [] : $items, 'overLimit' => $overLimit];
            }),
        ]);
    }

    public function show(Request $request, Organization $organization, Question $question, ManageQuestionBank $bank): Response
    {
        Gate::authorize('view', $question);
        $canManage = Gate::allows('manage', $question);
        $canEdit = Gate::allows('update', $question);
        $canReview = Gate::allows('review', $question);
        $canAssign = Gate::allows('manage', $organization)
            && in_array($question->status, [QuestionStatus::Submitted->value, QuestionStatus::InReview->value], true);

        $review = ($canManage || $canReview) ? $question->reviewTasks()
            ->with(['reviewer:id,name', 'comments.author:id,name'])
            ->latest('id')->first() : null;

        return Inertia::render('organizations/questions/show', [
            'question' => [
                ...$question->only(['id', 'name', 'question_type', 'question_text', 'default_mark', 'penalty', 'general_feedback',
                    'config_json', 'status', 'version', 'subject_id', 'category_id']),
                'answers' => $question->answers()->get(['answer_text', 'fraction', 'feedback']),
                'tags' => $question->tags()->orderBy('name')->get(['question_tags.id', 'question_tags.name'])->map->only(['id', 'name']),
                'subject' => $question->subject?->name,
                'category' => $question->category?->name,
                'author' => $question->author?->name,
            ],
            'canEdit' => $canEdit,
            'canManage' => $canManage,
            'canDuplicate' => Gate::allows('create', [Question::class, $organization]),
            'canReview' => $canReview,
            'canAssign' => $canAssign,
            'actions' => $canManage ? array_keys($bank->statusActions($question, $organization)) : [],
            'tags' => $canEdit ? $organization->tags()->orderBy('name')->get(['id', 'name']) : [],
            'teachers' => $canManage ? $this->members($organization, OrganizationRole::Teacher, $question->created_by) : [],
            'sharedWith' => $canManage ? $question->sharedWith()->pluck('users.id')->all() : [],
            'reviewers' => $canAssign ? $this->members($organization, OrganizationRole::Reviewer, $question->created_by) : [],
            'review' => $review === null ? null : [
                'reviewer' => $review->reviewer?->name,
                'assigned_to' => $review->assigned_to,
                'status' => $review->status,
                'comments' => $review->comments->sortBy('created_at')->values()->map(fn ($comment): array => [
                    'id' => $comment->id,
                    'body' => $comment->body,
                    'author' => $comment->author?->name,
                ]),
            ],
            'history' => $canManage ? $question->revisions()
                ->with('actor:id,name')->orderByDesc('version')->paginate(12, [
                    'id', 'changed_by', 'version', 'change_summary', 'previous_status', 'status', 'comment', 'created_at',
                ], 'history')->through(fn (QuestionRevision $revision): array => [
                    ...$revision->only(['id', 'version', 'change_summary', 'previous_status', 'status', 'comment']),
                    'actor' => $revision->actor?->name,
                    'created_at' => $revision->created_at->toISOString(),
                ]) : null,
        ]);
    }

    public function action(QuestionBankActionRequest $request, Organization $organization, ManageQuestionBank $bank, ?Question $question = null): RedirectResponse
    {
        $action = $request->string('action')->toString();

        if ($question !== null && $action === 'share') {
            $bank->share($organization, $request->user(), $question, array_values(array_map(intval(...), $request->array('user_ids'))));
        } else {
            $bank->apply($organization, $request->user(), [
                'action' => $action,
                'question_ids' => $question === null ? $request->ulids('question_ids') : [$question->id],
                'category_id' => $request->filled('category_id') ? $request->string('category_id')->lower()->toString() : null,
                'subject_id' => $request->filled('subject_id') ? $request->string('subject_id')->lower()->toString() : null,
                'tag_ids' => $request->ulids('tag_ids'),
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Perubahan bank soal disimpan.']);

        return back();
    }

    public function duplicate(Request $request, Organization $organization, Question $question, DuplicateQuestion $duplicate): RedirectResponse
    {
        $copy = $duplicate->handle($organization, $request->user(), $question);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Salinan soal dibuat sebagai draf.']);

        return to_route('organizations.questions.edit', [$organization, $copy]);
    }

    public function revision(Organization $organization, Question $question, QuestionRevision $revision): JsonResponse
    {
        Gate::authorize('manage', $question);
        $snapshot = $revision->snapshot;

        return response()->json([...$snapshot['question'], 'answers' => $snapshot['answers']]);
    }

    public function restore(Request $request, Organization $organization, Question $question, QuestionRevision $revision, ManageQuestionBank $bank): RedirectResponse
    {
        $bank->restoreRevision($organization, $request->user(), $question, $revision);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Revisi dipulihkan sebagai draf baru.']);

        return to_route('organizations.questions.show', [$organization, $question]);
    }

    /** @return Collection<int, User> */
    private function members(Organization $organization, OrganizationRole $role, ?int $owner): Collection
    {
        return User::query()->whereIn('id', $organization->memberships()->where('role', $role)
            ->where('user_id', '!=', $owner ?? 0)->select('user_id'))->orderBy('name')->get(['id', 'name']);
    }
}
