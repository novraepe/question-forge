<?php

namespace App\Actions\Ai\Providers;

use Illuminate\Support\Facades\Http;

final readonly class ChatCompletionsProvider implements AiProvider
{
    public function __construct(
        private string $url,
        #[\SensitiveParameter] private string $key,
        private string $model,
        private int $timeout = 35,
        private bool $includeSchemaInPrompt = false,
    ) {}

    /** @param array<string, mixed> $schema */
    public function complete(string $name, string $instructions, string $input, array $schema, int $maxTokens): ProviderOutput
    {
        if ($this->includeSchemaInPrompt) {
            $instructions .= "\nReturn only a JSON object matching this exact JSON Schema. Include every required field, use null where permitted, and omit extra fields.\n"
                .json_encode($schema, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        $response = ProviderRequest::post(Http::withToken($this->key), $this->url, [
            'model' => $this->model,
            'max_completion_tokens' => $maxTokens,
            'messages' => [
                ['role' => 'system', 'content' => $instructions],
                ['role' => 'user', 'content' => $input],
            ],
            'response_format' => [
                'type' => 'json_schema',
                'json_schema' => ['name' => $name, 'strict' => true, 'schema' => $schema],
            ],
        ], $this->timeout);

        $reason = $response->json('choices.0.finish_reason');

        if (($reason !== null && $reason !== 'stop') || $response->json('choices.0.message.refusal') !== null) {
            throw new ProviderFailure('incomplete_response', 'Provider AI menolak atau memotong hasil permintaan.');
        }

        return ProviderOutput::fromResponse(
            $response,
            $response->json('choices.0.message.content'),
            $response->json('usage.prompt_tokens'),
            $response->json('usage.completion_tokens'),
        );
    }
}
