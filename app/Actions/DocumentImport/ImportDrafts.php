<?php

namespace App\Actions\DocumentImport;

use App\Actions\QuestionEditor\MapQuestionImages;
use App\Actions\QuestionEditor\PrepareQuestion;
use App\Actions\QuestionEditor\QuestionDraftRules;
use App\Models\ImportBatch;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ImportDrafts
{
    public function __construct(private QuestionDraftRules $rules, private PrepareQuestion $prepare, private MapQuestionImages $images) {}

    /** @param array<string, mixed> $payload
     * @param  array<string, string>|null  $urls
     * @return array{attributes: array<string, mixed>, answers: list<array<string, mixed>>, mediaIds: list<string>}
     */
    public function prepare(ImportBatch $batch, User $actor, array $payload, ?array $urls = null): array
    {
        $input = Validator::make($payload, $this->rules->for($batch->organization, $payload['question_type'] ?? null))->validate();

        return $this->prepare->handle($batch->organization, $actor, $input, null, stagedUrls: $urls ?? $this->urls($batch));
    }

    /** @param array{attributes: array<string, mixed>, answers: list<array<string, mixed>>, mediaIds: list<string>} $prepared
     * @return array<string, mixed>
     */
    public function payload(array $prepared): array
    {
        $attributes = $prepared['attributes'];
        $attributes['question_type'] = $attributes['question_type']->value;
        $attributes['config'] = $attributes['config_json'];
        unset($attributes['question_text'], $attributes['general_feedback'], $attributes['config_json']);
        $attributes['answers'] = array_map(fn (array $answer): array => [
            'answer_text' => $answer['answer_json'] === null ? $answer['answer_text'] : null,
            'answer_json' => $answer['answer_json'],
            'feedback_json' => $answer['feedback_json'],
            'fraction' => $answer['fraction'],
        ], $prepared['answers']);

        return $attributes;
    }

    /** @return array<string, string> */
    public function urls(ImportBatch $batch): array
    {
        $urls = [];

        foreach (array_keys($batch->assets ?? []) as $id) {
            $urls[$id] = route('organizations.imports.image', [$batch->organization, $batch, $id], absolute: false);
        }

        return $urls;
    }

    /** @param array<mixed> $values
     * @param  array<string, string>  $replacements
     * @return array<mixed>
     */
    public function replaceImages(array $values, array $replacements, bool $replaceIds = false): array
    {
        return $this->images->handle($values, $replacements, $replaceIds ? 'mediaId' : 'src');
    }

    /** @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function materialize(ImportBatch $batch, User $actor, array $payload): array
    {
        $prepared = $this->prepare($batch, $actor, $payload);
        $replacements = [];
        $assets = $batch->assets ?? [];

        foreach ($prepared['mediaIds'] as $id) {
            $asset = $assets[$id] ?? null;

            if ($asset === null) {
                continue;
            }

            if (! Storage::disk($batch->disk)->exists($asset['path'])) {
                throw ValidationException::withMessages(['media' => 'Gambar sumber hilang. Hapus gambar atau unggah ulang dokumen.']);
            }

            $media = $batch->organization->questionMedia()->create([
                'uploaded_by' => $actor->id, 'disk' => $batch->disk, 'path' => $asset['path'], 'original_name' => $asset['name'],
                'mime_type' => $asset['mime'], 'size_bytes' => $asset['size'], 'checksum' => $asset['checksum'],
            ]);
            $replacements[$id] = $media->id;
        }

        return $this->replaceImages($this->payload($prepared), $replacements, replaceIds: true);
    }
}
