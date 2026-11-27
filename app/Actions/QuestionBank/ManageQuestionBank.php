<?php

namespace App\Actions\QuestionBank;

use App\Models\Organization;
use App\Models\OrganizationRole;
use App\Models\Question;
use App\Models\QuestionRevision;
use App\Models\QuestionStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ManageQuestionBank
{
    public function __construct(private QuestionRevisions $revisions) {}

    /** @return array<string, QuestionStatus> */
    public function statusActions(Question $question, Organization $organization): array
    {
        return match (QuestionStatus::from($question->status)) {
            QuestionStatus::Draft => [
                'submit' => QuestionStatus::Submitted,
                'archive' => QuestionStatus::Archived,
                ...($organization->requiresQuestionReview() ? [] : ['approve_direct' => QuestionStatus::Approved]),
            ],
            QuestionStatus::Approved, QuestionStatus::RevisionRequested => ['archive' => QuestionStatus::Archived],
            QuestionStatus::Archived => ['restore' => QuestionStatus::Draft],
            default => [],
        };
    }

    /** @param array{action: string, question_ids: list<string>, category_id?: string|null, subject_id?: string|null, tag_ids?: list<string>} $data */
    public function apply(Organization $organization, User $actor, array $data): void
    {
        DB::transaction(function () use ($organization, $actor, $data): void {
            $scope = Organization::query()->lockForUpdate()->findOrFail($organization->id);
            $questions = $scope->questions()->whereKey($data['question_ids'])->orderBy('id')->get();
            abort_unless($questions->count() === count($data['question_ids']), 404);

            foreach ($questions as $question) {
                $question->setRelation('organization', $scope);
                $this->applyOne($scope, $actor, $question, $data);
            }
        }, attempts: 3);
    }

    /** @param array{action: string, category_id?: string|null, subject_id?: string|null, tag_ids?: list<string>} $data */
    private function applyOne(Organization $organization, User $actor, Question $question, array $data): void
    {
        $action = $data['action'];
        $previous = $question->status;

        if (in_array($action, ['category', 'subject', 'tag', 'replace_tags'], true)) {
            Gate::forUser($actor)->authorize('manage', $question);

            if (! QuestionStatus::from($question->status)->allowsEditing()) {
                throw ValidationException::withMessages(['action' => 'Klasifikasi soal tidak dapat diubah pada status ini.']);
            }

            $this->revisions->ensureCurrent($question);
            $summary = match ($action) {
                'category' => $this->classify($organization, $question, 'category_id', $data['category_id'] ?? null),
                'subject' => $this->classify($organization, $question, 'subject_id', $data['subject_id'] ?? null),
                default => $this->tag($organization, $question, $data['tag_ids'] ?? [], $action === 'replace_tags'),
            };
        } else {
            Gate::forUser($actor)->authorize('manage', $question);
            $status = $this->statusActions($question, $organization)[$action] ?? null;

            if ($status === null) {
                throw ValidationException::withMessages(['action' => 'Tindakan tidak tersedia pada status soal saat ini.']);
            }

            $this->revisions->ensureCurrent($question);
            $question->status = $status->value;
            $summary = match ($action) {
                'submit' => 'Diajukan untuk review',
                'archive' => 'Diarsipkan',
                'restore' => 'Dikembalikan dari arsip',
                default => 'Disetujui langsung',
            };
        }

        $question->version++;
        $question->save();
        $this->revisions->record($question, $actor, $summary, $previous);
    }

    private function classify(Organization $organization, Question $question, string $field, ?string $id): string
    {
        $records = $field === 'category_id' ? $organization->categories() : $organization->subjects();

        if ($id !== null && ! $records->whereKey($id)->exists()) {
            throw ValidationException::withMessages([$field => 'Pilihan harus berasal dari organisasi ini.']);
        }

        $question->setAttribute($field, $id);

        return $field === 'category_id' ? 'Kategori diperbarui' : 'Mata pelajaran diperbarui';
    }

    /** @param list<string> $ids */
    private function tag(Organization $organization, Question $question, array $ids, bool $replace): string
    {
        if ($organization->tags()->whereKey($ids)->count() !== count($ids)) {
            throw ValidationException::withMessages(['tag_ids' => 'Tag harus berasal dari organisasi ini.']);
        }

        if ($replace) {
            $question->tags()->syncWithPivotValues($ids, ['organization_id' => $organization->id]);
        } else {
            $question->tags()->syncWithPivotValues($ids, ['organization_id' => $organization->id], detaching: false);
        }

        return 'Tag diperbarui';
    }

    /** @param list<int|string> $userIds */
    public function share(Organization $organization, User $actor, Question $question, array $userIds): void
    {
        DB::transaction(function () use ($organization, $actor, $question, $userIds): void {
            $scope = Organization::query()->lockForUpdate()->findOrFail($organization->id);
            $record = $scope->questions()->findOrFail($question->id);
            Gate::forUser($actor)->authorize('manage', $record);
            $members = $scope->memberships()->where('role', OrganizationRole::Teacher)
                ->whereIn('user_id', $userIds)->where('user_id', '!=', $record->created_by ?? 0)->count();

            if ($members !== count($userIds)) {
                throw ValidationException::withMessages(['user_ids' => 'Pilih guru lain yang masih menjadi anggota organisasi.']);
            }

            $record->sharedWith()->sync($userIds);
        }, attempts: 3);
    }

    public function restoreRevision(Organization $organization, User $actor, Question $question, QuestionRevision $revision): void
    {
        DB::transaction(function () use ($organization, $actor, $question, $revision): void {
            $scope = Organization::query()->lockForUpdate()->findOrFail($organization->id);
            $record = $scope->questions()->findOrFail($question->id);
            Gate::forUser($actor)->authorize('update', $record);
            $snapshot = $record->revisions()->findOrFail($revision->id)->snapshot;
            $previous = $record->status;
            $this->revisions->ensureCurrent($record);
            $fields = $snapshot['question'];

            foreach (['subject_id' => $scope->subjects(), 'category_id' => $scope->categories()] as $field => $records) {
                if (isset($fields[$field]) && ! $records->whereKey($fields[$field])->exists()) {
                    $fields[$field] = null;
                }
            }

            $record->update([...$fields, 'status' => QuestionStatus::Draft->value, 'version' => $record->version + 1]);
            $record->answers()->delete();
            $record->answers()->createMany($snapshot['answers']);
            $tagIds = $scope->tags()->whereKey($snapshot['tag_ids'])->pluck('id')->all();
            $record->tags()->syncWithPivotValues($tagIds, ['organization_id' => $scope->id]);
            $this->revisions->record($record, $actor, 'Dipulihkan dari versi '.$revision->version, $previous);
        }, attempts: 3);
    }
}
