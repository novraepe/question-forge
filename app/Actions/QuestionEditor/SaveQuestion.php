<?php

namespace App\Actions\QuestionEditor;

use App\Actions\QuestionBank\QuestionRevisions;
use App\Models\Organization;
use App\Models\Question;
use App\Models\QuestionStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SaveQuestion
{
    public function __construct(private PrepareQuestion $prepareQuestion, private QuestionRevisions $revisions) {}

    /** @param array<string, mixed> $input */
    public function handle(Organization $organization, User $user, array $input, ?Question $question = null): Question
    {
        return DB::transaction(function () use ($organization, $user, $input, $question): Question {
            $lockedOrganization = Organization::query()->lockForUpdate()->findOrFail($organization->id);
            $record = $question === null ? null : $lockedOrganization->questions()->findOrFail($question->id);

            if ($record === null) {
                Gate::forUser($user)->authorize('create', [Question::class, $lockedOrganization]);
            } else {
                Gate::forUser($user)->authorize('update', $record);

                if ($record->version !== (int) $input['version']) {
                    throw ValidationException::withMessages(['version' => 'Draf sudah diubah. Muat ulang halaman sebelum menyimpan perubahan.']);
                }
            }

            if (isset($input['subject_id']) && ! $lockedOrganization->subjects()->whereKey($input['subject_id'])->exists()) {
                throw ValidationException::withMessages(['subject_id' => 'Mata pelajaran tidak lagi tersedia.']);
            }

            if (isset($input['category_id']) && ! $lockedOrganization->categories()->whereKey($input['category_id'])->exists()) {
                throw ValidationException::withMessages(['category_id' => 'Kategori tidak lagi tersedia.']);
            }

            $prepared = $this->prepareQuestion->handle($lockedOrganization, $user, $input, $record, lockMedia: true);

            $previous = $record?->status;

            if ($record === null) {
                $record = $lockedOrganization->questions()->create([
                    ...$prepared['attributes'],
                    'created_by' => $user->id,
                    'status' => QuestionStatus::Draft->value,
                    'version' => 1,
                ]);
            } else {
                $this->revisions->ensureCurrent($record);
                $record->update([
                    ...$prepared['attributes'],
                    'status' => QuestionStatus::Draft->value,
                    'version' => $record->version + 1,
                ]);
                $record->answers()->delete();
            }

            $record->answers()->createMany($prepared['answers']);

            if ($prepared['mediaIds'] !== []) {
                $lockedOrganization->questionMedia()
                    ->whereIn('id', $prepared['mediaIds'])
                    ->whereNull('question_id')
                    ->update(['question_id' => $record->id]);
            }

            $this->revisions->record($record, $user, $previous === null ? 'Draf dibuat' : 'Isi soal diperbarui', $previous);

            return $record;
        }, attempts: 3);
    }
}
