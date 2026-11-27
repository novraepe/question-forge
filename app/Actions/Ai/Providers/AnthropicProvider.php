<?php

namespace App\Actions\Ai\Providers;

use Illuminate\Support\Facades\Http;

final readonly class AnthropicProvider implements AiProvider
{
    public function __construct(#[\SensitiveParameter] private string $key, private string $model) {}

    /** @param array<string, mixed> $schema */
    public function complete(string $name, string $instructions, string $input, array $schema, int $maxTokens): ProviderOutput
    {
        $response = ProviderRequest::post(Http::withHeaders([
            'x-api-key' => $this->key,
            'anthropic-version' => '2026-10-21',
        ]), 'https://api.anthropic.com/v1/messages', [
            'model' => $this->model,
            'max_tokens' => $maxTokens,
            'system' => $instructions,
            'messages' => [['role' => 'user', 'content' => $input]],
            'output_config' => ['format' => ['type' => 'json_schema', 'schema' => $schema]],
        ]);

        if ($response->json('stop_reason') !== 'end_turn' || $response->json('content.0.type') !== 'text') {
            throw new ProviderFailure('incomplete_response', 'Provider AI menolak atau memotong hasil permintaan.');
        }

        return ProviderOutput::fromResponse(
            $response,
            $response->json('content.0.text'),
            $response->json('usage.input_tokens'),
            $response->json('usage.output_tokens'),
        );
    }
}
