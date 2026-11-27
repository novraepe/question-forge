<?php

namespace App\Actions\QuestionBank;

use App\Models\Organization;
use App\Models\OrganizationRole;
use App\Models\Question;
use App\Models\QuestionStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ReviewQuestion
{
    public function __construct(private QuestionRevisions $revisions) {}

    public function handle(Organization $organization, User $actor, Question $question, string $action, int $reviewerId, ?string $note): void
    {
        DB::transaction(function () use ($organization, $actor, $question, $action, $reviewerId, $note): void {
            $scope = Organization::query()->lockForUpdate()->findOrFail($organization->id);
            $record = $scope->questions()->findOrFail($question->id);
            $record->setRelation('organization', $scope);

            if ($action === 'assign') {
                Gate::forUser($actor)->authorize('manage', $scope);
                $this->assign($scope, $record, $actor, $reviewerId);

                return;
            }

            Gate::forUser($actor)->authorize('review', $record);
            $task = $record->activeReviews()->where('assigned_to', $actor->id)->sole();

            if ($action === 'comment') {
                $task->comments()->create(['user_id' => $actor->id, 'body' => $note]);

                return;
            }

            $approved = $action === 'approve';
            $status = $approved ? QuestionStatus::Approved : QuestionStatus::RevisionRequested;
            $task->update(['status' => $status->value, 'completed_at' => now()]);
            $this->changeStatus($record, $actor, $status, $approved ? 'Disetujui reviewer' : 'Revisi diminta', $note);
        }, attempts: 3);
    }

    private function assign(Organization $organization, Question $question, User $actor, int $reviewerId): void
    {
        if (! in_array($question->status, [QuestionStatus::Submitted->value, QuestionStatus::InReview->value], true)) {
            throw ValidationException::withMessages(['action' => 'Ajukan soal untuk review sebelum menugaskan reviewer.']);
        }

        if ($question->created_by === $reviewerId || ! $organization->memberships()
            ->where('role', OrganizationRole::Reviewer)->where('user_id', $reviewerId)->exists()) {
            throw ValidationException::withMessages(['reviewer_id' => 'Pilih reviewer organisasi selain pembuat soal.']);
        }

        if ($question->activeReviews()->where('assigned_to', $reviewerId)->exists()) {
            return;
        }

        $question->activeReviews()->update(['status' => 'reassigned', 'completed_at' => now()]);
        $question->reviewTasks()->create([
            'assigned_to' => $reviewerId,
            'assigned_by' => $actor->id,
            'status' => QuestionStatus::InReview->value,
        ]);
        $this->changeStatus($question, $actor, QuestionStatus::InReview, 'Reviewer ditugaskan');
    }

    private function changeStatus(Question $question, User $actor, QuestionStatus $status, string $summary, ?string $note = null): void
    {
        $previous = $question->status;
        $this->revisions->ensureCurrent($question);
        $question->update(['status' => $status->value, 'version' => $question->version + 1]);
        $this->revisions->record($question, $actor, $summary, $previous, $note);
    }
}
