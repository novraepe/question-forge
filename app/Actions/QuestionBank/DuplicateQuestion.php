<?php

namespace App\Actions\QuestionBank;

use App\Actions\QuestionEditor\PrepareQuestion;
use App\Models\Organization;
use App\Models\Question;
use App\Models\QuestionMedia;
use App\Models\QuestionStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DuplicateQuestion
{
    public function __construct(private QuestionRevisions $revisions, private PrepareQuestion $prepare) {}

    public function handle(Organization $organization, User $actor, Question $question): Question
    {
        return DB::transaction(function () use ($organization, $actor, $question): Question {
            $scope = Organization::query()->lockForUpdate()->findOrFail($organization->id);
            $original = $scope->questions()->findOrFail($question->id);
            Gate::forUser($actor)->authorize('create', [Question::class, $scope]);
            Gate::forUser($actor)->authorize('view', $original);

            $source = $this->revisions->snapshot($original);
            $copy = $scope->questions()->create([
                ...$source['question'],
                'name' => Str::substr($original->name, 0, 240).' (Salinan)',
                'status' => QuestionStatus::Draft->value,
                'created_by' => $actor->id,
                'version' => 1,
            ]);

            $media = $original->media()->get()->keyBy('id');
            $copied = [];
            $fields = $this->replaceMedia($source['question'], $media->all(), $scope, $copy, $actor, $copied);
            $answers = $this->replaceMedia($source['answers'], $media->all(), $scope, $copy, $actor, $copied);
            $prepared = $this->prepare->handle($scope, $actor, [
                ...$fields,
                'name' => $copy->name,
                'question_type' => $original->question_type->value,
                'config' => $fields['config_json'],
                'answers' => $answers,
            ], $copy);

            $copy->update($prepared['attributes']);
            $copy->answers()->createMany($prepared['answers']);
            $copy->tags()->syncWithPivotValues($source['tag_ids'], ['organization_id' => $scope->id]);
            $this->revisions->record($copy, $actor, 'Disalin dari soal lain');

            return $copy;
        }, attempts: 3);
    }

    /**
     * @param  array<mixed>  $values
     * @param  array<string, QuestionMedia>  $media
     * @param  array<string, string>  $copied
     * @return array<mixed>
     */
    private function replaceMedia(array $values, array $media, Organization $organization, Question $copy, User $actor, array &$copied): array
    {
        if (($values['type'] ?? null) === 'image') {
            $id = data_get($values, 'attrs.mediaId');
            if (! is_string($id) || ! isset($media[$id])) {
                throw ValidationException::withMessages(['question' => 'Gambar sumber tidak tersedia untuk disalin.']);
            }

            if (! isset($copied[$id])) {
                $original = $media[$id];

                if (! Storage::disk($original->disk)->exists($original->path)) {
                    throw ValidationException::withMessages(['question' => 'File gambar sumber tidak ditemukan.']);
                }

                $image = $organization->questionMedia()->make([
                    ...$original->only(['disk', 'path', 'original_name', 'mime_type', 'size_bytes', 'checksum']),
                    'uploaded_by' => $actor->id,
                ]);
                $image->question_id = $copy->id;
                $image->save();
                $copied[$id] = $image->id;
            }

            $values['attrs']['mediaId'] = $copied[$id];

            return $values;
        }

        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $values[$key] = $this->replaceMedia($value, $media, $organization, $copy, $actor, $copied);
            }
        }

        return $values;
    }
}
