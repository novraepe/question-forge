<?php

namespace App\Actions\Ai;

use App\Actions\Ai\Providers\ProviderFailure;
use App\Models\AiTask;
use JsonException;
use stdClass;

class AiOutput
{
    public const array BloomLevels = ['C1', 'C2', 'C3', 'C4', 'C5', 'C6'];

    public const array Difficulties = ['easy', 'medium', 'hard'];

    public const array CognitiveLevels = ['lots' => ['C1', 'C2', 'C3'], 'hots' => ['C4', 'C5', 'C6']];

    /** @param array{question_type: string, difficulty: string, cognitive_level: string, count: int}|null $composition
     * @return array<string, mixed>
     */
    public function schema(AiTask $task, ?array $composition = null, bool $referenceRequired = false): array
    {
        $text = ['type' => 'string'];
        $optionalText = ['type' => ['string', 'null']];
        $number = ['type' => 'number'];
        $bloom = ['type' => ['string', 'null'], 'enum' => [...self::BloomLevels, null]];
        $difficulty = ['type' => ['string', 'null'], 'enum' => [...self::Difficulties, null]];
        $warnings = $this->items($text);
        $answer = $this->object([
            'text' => $text,
            'fraction' => ['type' => ['number', 'null']],
            'feedback' => $optionalText,
        ]);

        return $this->object(match ($task) {
            AiTask::Generate => ['questions' => $this->items($this->object([
                ...($composition === null ? [] : ['question_type' => [...$text, 'enum' => [$composition['question_type']]]]),
                'name' => $text,
                'prompt' => $text,
                'answers' => $this->items($answer),
                'correct_answer' => ['type' => ['boolean', 'null']],
                'general_feedback' => $optionalText,
                'default_mark' => $number,
                'penalty' => $number,
                'difficulty' => $composition === null ? $difficulty : [...$text, 'enum' => [$composition['difficulty']]],
                'bloom_level' => $composition === null ? $bloom : [...$text, 'enum' => self::CognitiveLevels[$composition['cognitive_level']]],
                ...(($composition['question_type'] ?? null) === 'matching' ? [
                    'matching_pairs' => $this->items($this->object(['left' => $text, 'right' => $text])),
                ] : []),
                ...($referenceRequired ? ['reference_status' => [...$text, 'enum' => ['supported', 'insufficient']]] : []),
                'warnings' => $warnings,
            ]))],
            AiTask::Distractors => [
                'distractors' => $this->items($this->object(['text' => $text, 'feedback' => $optionalText])),
                'warnings' => $warnings,
            ],
            AiTask::Feedback => [
                'general_feedback' => $text,
                'answer_feedback' => $this->items($this->object(['position' => ['type' => 'integer'], 'text' => $text])),
                'warnings' => $warnings,
            ],
            AiTask::Rewrite => [
                'name' => $text,
                'prompt' => $text,
                'difficulty' => $difficulty,
                'warnings' => $warnings,
            ],
            AiTask::Bloom => [
                'bloom_level' => $bloom,
                'rationale' => $text,
                'warnings' => $warnings,
            ],
            AiTask::Analyze => [
                'summary' => $text,
                'findings' => $this->items($this->object([
                    'category' => $text,
                    'severity' => ['type' => 'string', 'enum' => ['low', 'medium', 'high']],
                    'message' => $text,
                    'suggestion' => $text,
                ])),
                'warnings' => $warnings,
            ],
        });
    }

    /** @param array<string, mixed> $schema
     * @return array<string, mixed>
     */
    public function decode(string $json, array $schema): array
    {
        try {
            $value = json_decode($json, false, 32, JSON_THROW_ON_ERROR);
            $decoded = $this->checked($value, $schema);
        } catch (JsonException) {
            $decoded = null;
        }

        if (! is_array($decoded)) {
            throw new ProviderFailure('invalid_schema', 'Struktur hasil AI tidak sesuai permintaan.');
        }

        return $decoded;
    }

    /** @param array<string, mixed> $schema
     * @return list<array{item: array<string, mixed>|null, error: string|null}>
     */
    public function generationItems(string $json, array $schema, int $count): array
    {
        try {
            $value = json_decode($json, false, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new ProviderFailure('invalid_schema', 'Struktur hasil AI tidak sesuai permintaan.');
        }

        if (! $value instanceof stdClass || array_keys(get_object_vars($value)) !== ['questions']
            || ! is_array($value->questions) || ! array_is_list($value->questions)) {
            throw new ProviderFailure('invalid_schema', 'Struktur hasil AI tidak sesuai permintaan.');
        }
        if (count($value->questions) !== $count) {
            throw new ProviderFailure('invalid_count', 'Jumlah soal dari provider berbeda dari permintaan.');
        }

        $itemSchema = $schema['properties']['questions']['items'];

        return array_map(function (mixed $item) use ($itemSchema): array {
            try {
                return ['item' => $this->checked($item, $itemSchema, 'soal'), 'error' => null];
            } catch (ProviderFailure $error) {
                return ['item' => null, 'error' => $error->getMessage()];
            }
        }, $value->questions);
    }

    /** @param array<string, mixed> $schema */
    private function checked(mixed $value, array $schema, ?string $path = null): mixed
    {
        $types = (array) $schema['type'];
        $type = match (true) {
            $value instanceof stdClass => 'object',
            is_array($value) => 'array',
            is_string($value) => 'string',
            is_int($value) && in_array('integer', $types, true) => 'integer',
            is_int($value) || (is_float($value) && is_finite($value)) => 'number',
            is_bool($value) => 'boolean',
            $value === null => 'null',
            default => '',
        };

        if (! in_array($type, $types, true)
            || (isset($schema['enum']) && ! in_array($value, $schema['enum'], true))
            || ($type === 'string' && mb_strlen($value) > 6000)
            || ($type === 'array' && count($value) > 20)) {
            throw new ProviderFailure('invalid_schema', $path === null
                ? 'Struktur hasil AI tidak sesuai permintaan.'
                : "Kolom {$path} memiliki tipe, nilai, atau panjang yang tidak sesuai.");
        }

        if ($type === 'object') {
            $object = get_object_vars($value);
            $properties = $schema['properties'];

            $missing = array_key_first(array_diff_key($properties, $object));
            if ($missing !== null) {
                throw new ProviderFailure('invalid_schema', $path === null
                    ? 'Struktur hasil AI tidak sesuai permintaan.'
                    : "Kolom {$path}.{$missing} wajib ada.");
            }
            if (array_diff_key($object, $properties) !== []) {
                throw new ProviderFailure('invalid_schema', $path === null
                    ? 'Struktur hasil AI tidak sesuai permintaan.'
                    : "Objek {$path} memiliki kolom tambahan di luar skema.");
            }

            foreach ($properties as $key => $property) {
                $object[$key] = $this->checked($object[$key], $property, $path === null ? null : "{$path}.{$key}");
            }

            return $object;
        }

        if ($type === 'array') {
            return array_map(fn (mixed $item): mixed => $this->checked($item, $schema['items'], $path === null ? null : $path.'[]'), $value);
        }

        return $value;
    }

    /** @param array<string, array<string, mixed>> $properties
     * @return array<string, mixed>
     */
    private function object(array $properties): array
    {
        return ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties), 'additionalProperties' => false];
    }

    /** @param array<string, mixed> $schema
     * @return array<string, mixed>
     */
    private function items(array $schema): array
    {
        return ['type' => 'array', 'items' => $schema];
    }
}
