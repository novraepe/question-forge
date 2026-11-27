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

    /** @return array<string, mixed> */
    public function schema(AiTask $task): array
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
                'name' => $text,
                'prompt' => $text,
                'answers' => $this->items($answer),
                'correct_answer' => ['type' => ['boolean', 'null']],
                'general_feedback' => $optionalText,
                'default_mark' => $number,
                'penalty' => $number,
                'difficulty' => $difficulty,
                'bloom_level' => $bloom,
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
            throw new ProviderFailure('invalid_schema', 'Struktur hasil AI tidak sesuai skema. Buat permintaan baru.');
        }

        return $decoded;
    }

    /** @param array<string, mixed> $schema */
    private function checked(mixed $value, array $schema): mixed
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
            throw new ProviderFailure('invalid_schema', 'Struktur hasil AI tidak sesuai skema. Buat permintaan baru.');
        }

        if ($type === 'object') {
            $object = get_object_vars($value);
            $properties = $schema['properties'];

            if (array_diff_key($properties, $object) !== [] || array_diff_key($object, $properties) !== []) {
                throw new ProviderFailure('invalid_schema', 'Struktur hasil AI tidak sesuai skema. Buat permintaan baru.');
            }

            foreach ($properties as $key => $property) {
                $object[$key] = $this->checked($object[$key], $property);
            }

            return $object;
        }

        if ($type === 'array') {
            return array_map(fn (mixed $item): mixed => $this->checked($item, $schema['items']), $value);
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
