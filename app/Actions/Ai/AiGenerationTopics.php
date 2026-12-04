<?php

namespace App\Actions\Ai;

class AiGenerationTopics
{
    public const int MaxTopics = 10;

    public const int MaxReferences = 5;

    public const int MaxReferenceCharacters = 12_000;

    public function __construct(private AiPrompt $prompt) {}

    /**
     * @param  list<array{id: int|string, name: string, scope?: string|null}>  $topics
     * @param  list<array{topic_id?: int|string|null, text: string}>  $references
     * @return array{topics: array<int, array{name: string, scope: string}>, reference_sources: list<array{topic_id: int|null, text: string}>}
     */
    public function snapshot(array $topics, array $references): array
    {
        $indexed = [];
        foreach ($topics as $topic) {
            $indexed[(int) $topic['id']] = [
                'name' => $this->prompt->redact($topic['name'], 255),
                'scope' => $this->prompt->redact($topic['scope'] ?? '', 1500),
            ];
        }

        return [
            'topics' => $indexed,
            'reference_sources' => array_map(fn (array $source): array => [
                'topic_id' => isset($source['topic_id']) ? (int) $source['topic_id'] : null,
                'text' => $this->prompt->redact($source['text']),
            ], $references),
        ];
    }

    /** @param array<string, mixed> $payload
     * @return array{topic: string, material_scope: string, references: list<string>}
     */
    public function context(array $payload, int $topicId): array
    {
        $topic = $payload['topics'][$topicId];
        $manual = $payload['context']['reference'] ?? '';
        $references = $manual === '' ? [] : [$manual];

        foreach ($payload['reference_sources'] as $source) {
            if ($source['topic_id'] === null || $source['topic_id'] === $topicId) {
                $references[] = $source['text'];
            }
        }

        return ['topic' => $topic['name'], 'material_scope' => $topic['scope'], 'references' => $references];
    }
}
