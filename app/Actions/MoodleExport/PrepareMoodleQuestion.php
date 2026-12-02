<?php

namespace App\Actions\MoodleExport;

use App\Actions\QuestionEditor\PrepareQuestion;
use App\Actions\QuestionEditor\QuestionDraftRules;
use App\Models\Organization;
use App\Models\Question;
use App\Models\QuestionAnswer;
use App\Models\QuestionCategory;
use App\Models\QuestionTag;
use App\Models\QuestionType;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class PrepareMoodleQuestion
{
    private const array ImageExtensions = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp'];

    // Moodle 5.1 question_bank::fraction_options_full() and match_grade_options().
    private const array GradeOptions = [
        0, 0.05, 0.1, 0.1111111, 0.125, 0.1428571, 0.1666667, 0.2, 0.25, 0.3,
        0.3333333, 0.4, 0.5, 0.6, 0.6666667, 0.7, 0.75, 0.8, 0.8333333, 0.9, 1,
    ];

    public function __construct(private QuestionDraftRules $rules, private PrepareQuestion $prepare) {}

    /**
     * @param  array<string, QuestionCategory>  $categories
     * @return array{type: QuestionType, category: string, attributes: array<string, mixed>, answers: list<array<string, mixed>>, tags: list<string>, assets: array<string, string>, warnings: list<array{question_id: string|null, name: string|null, field: string, message: string}>}
     */
    public function handle(Organization $organization, User $user, Question $question, array $categories): array
    {
        $type = $question->question_type;
        $input = [
            ...$question->only(['name', 'content_json', 'general_feedback_json', 'default_mark', 'penalty', 'bloom_level', 'difficulty']),
            'question_type' => $type->value,
            'config' => $question->config_json,
            'answers' => $question->answers->map(fn (QuestionAnswer $answer): array => $answer->only([
                'answer_text', 'answer_json', 'feedback_json', 'fraction',
            ]))->all(),
        ];
        $images = $question->media->keyBy('id');
        $urls = [];

        foreach ($images as $id => $media) {
            $extension = self::ImageExtensions[$media->mime_type] ?? null;

            if ($media->organization_id === $organization->id && $extension !== null) {
                $urls[$id] = '@@PLUGINFILE@@/qf-'.$id.'.'.$extension;
            }
        }

        try {
            $validated = Validator::make($input, $this->rules->for($organization, $type->value))->validate();
            $prepared = $this->prepare->handle($organization, $user, $validated, $question, stagedUrls: $urls);
        } catch (ValidationException $error) {
            $issues = [];

            foreach ($error->errors() as $field => $messages) {
                $issues[] = ExportValidationFailure::issue($field, $messages[0], $question);
            }

            throw new ExportValidationFailure($issues);
        }

        $attributes = $prepared['attributes'];
        $answers = $prepared['answers'];
        $issues = [];
        $warnings = [];
        $this->checkText($question, 'name', $attributes['name'], $issues);
        $this->checkText($question, 'content_json', $attributes['question_text'], $issues);
        $this->checkText($question, 'general_feedback_json', $attributes['general_feedback'] ?? '', $issues);
        $this->checkText($question, 'config.grader_info', $attributes['config_json']['grader_info'] ?? '', $issues);
        foreach ($attributes['config_json']['matching_pairs'] ?? [] as $index => $pair) {
            $this->checkText($question, "config.matching_pairs.{$index}.left", $pair['left'], $issues);
            $this->checkText($question, "config.matching_pairs.{$index}.right", $pair['right'], $issues);
        }
        if ($attributes['general_feedback'] === null && filled($question->general_feedback)) {
            $issues[] = ExportValidationFailure::issue('general_feedback_json', 'Buka editor dan simpan kembali umpan balik umum sebelum mengekspor.', $question);
        }
        $category = $this->category($organization, $question, $categories);
        $this->checkText($question, 'category_id', $category, $issues);
        $tags = array_values($question->tags->map(fn (QuestionTag $tag): string => $tag->name)->all());

        foreach ($tags as $tag) {
            $this->checkText($question, 'tags', $tag, $issues);
        }

        foreach ($answers as $index => &$answer) {
            $field = "answers.{$index}";
            $source = $input['answers'][$index];
            $fraction = (string) $source['fraction'];

            if ($type === QuestionType::TrueFalse && ($source['answer_text'] !== $answer['answer_text'] || (float) $fraction !== (float) $answer['fraction'])) {
                $issues[] = ExportValidationFailure::issue($field.'.fraction', 'Bobot atau urutan jawaban Benar/Salah bertentangan dengan kunci soal.', $question);
            }
            if (! $this->gradeSupported((float) $fraction)) {
                $issues[] = ExportValidationFailure::issue($field.'.fraction', "Bobot {$fraction}% tidak tersedia pada Moodle 5.1. Ubah bobot soal sebelum mengekspor.", $question);
            }
            if ($answer['feedback'] === null && filled($question->answers[$index]->feedback)) {
                $issues[] = ExportValidationFailure::issue($field.'.feedback_json', 'Buka editor dan simpan kembali umpan balik jawaban sebelum mengekspor.', $question);
            }

            $answer['fraction'] = $fraction;
            if ($type === QuestionType::ShortAnswer) {
                $answer['answer_text'] = str_replace('*', '\*', $answer['answer_text']);
            }

            $this->checkText($question, $field.'.answer_text', $answer['answer_text'], $issues);
            $this->checkText($question, $field.'.feedback_json', $answer['feedback'] ?? '', $issues);
        }
        unset($answer);

        foreach (['subject_id' => 'Mata pelajaran', 'difficulty' => 'Tingkat kesulitan', 'bloom_level' => 'Taksonomi Bloom'] as $field => $label) {
            if ($question->getAttribute($field) !== null) {
                $warnings[] = ExportValidationFailure::issue($field, "{$label} hanya tersimpan di QuestionForge.", $question);
            }
        }

        $assets = [];
        $assetBytes = 0;

        foreach ($prepared['mediaIds'] as $id) {
            $media = $images->get($id);
            if ($media === null || ! isset($urls[$id])) {
                $issues[] = ExportValidationFailure::issue('media.'.$id, 'Gambar tidak terhubung ke soal ini atau formatnya tidak didukung.', $question);

                continue;
            }

            $stream = Storage::disk($media->disk)->readStream($media->path);
            $sizeLimit = 5 * 1024 * 1024;
            $bytes = false;

            if (is_resource($stream)) {
                try {
                    $bytes = stream_get_contents($stream, $sizeLimit + 1);
                } finally {
                    fclose($stream);
                }
            }

            $info = is_string($bytes) && strlen($bytes) <= $sizeLimit ? @getimagesizefromstring($bytes) : false;
            if ($info === false || $info['mime'] !== $media->mime_type || ! hash_equals($media->checksum, hash('sha256', $bytes))) {
                $issues[] = ExportValidationFailure::issue('media.'.$id, 'Berkas gambar hilang, rusak, atau melebihi batas ukuran.', $question);

                continue;
            }

            $assetBytes += strlen($bytes);
            if ($assetBytes > intdiv(WriteMoodleXml::MaxBytes * 3, 4)) {
                throw new ExportValidationFailure([
                    ExportValidationFailure::issue('media', 'Total ukuran gambar pada soal terlalu besar untuk Moodle XML.', $question),
                ]);
            }

            $assets[basename($urls[$id])] = $bytes;
        }

        if ($issues !== []) {
            throw new ExportValidationFailure($issues);
        }

        return compact('type', 'category', 'attributes', 'answers', 'tags', 'assets', 'warnings');
    }

    /** @param list<array{question_id: string|null, name: string|null, field: string, message: string}> $issues */
    private function checkText(Question $question, string $field, string $value, array &$issues): void
    {
        if (preg_match('/\A[\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]*\z/u', $value) !== 1) {
            $issues[] = ExportValidationFailure::issue($field, 'Teks mengandung karakter yang tidak dapat disimpan dalam XML 1.0.', $question);
        }
    }

    private function gradeSupported(float $percentage): bool
    {
        $fraction = abs($percentage / 100);

        foreach (self::GradeOptions as $allowed) {
            if (abs($fraction - $allowed) < 0.00001) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, QuestionCategory> $categories */
    private function category(Organization $organization, Question $question, array $categories): string
    {
        $parts = [];
        $seen = [];
        $id = $question->category_id;

        while ($id !== null) {
            $category = $categories[$id] ?? null;
            if ($category === null || isset($seen[$id])) {
                throw new ExportValidationFailure([
                    ExportValidationFailure::issue('category_id', 'Hierarki kategori tidak valid pada organisasi ini.', $question),
                ]);
            }

            $parts[] = $category->name;
            $seen[$id] = true;
            $id = $category->parent_id;
        }

        $names = [$organization->name, ...array_reverse($parts)];
        $escaped = array_map(function (string $name): string {
            $value = str_replace('/', '//', $name);

            return (str_starts_with($value, '/') ? ' ' : '').$value.(str_ends_with($value, '/') ? ' ' : '');
        }, $names);

        return '$module$/QuestionForge/'.implode('/', $escaped);
    }
}
