<?php

namespace App\Actions\Ai\Providers;

use Illuminate\Support\Facades\Http;

final readonly class AnthropicProvider implements AiProvider
{
    public const string ApiVersion = '2026-10-21';

    public const string OutputLimitMessage = 'Jawaban Claude mencapai batas keluaran. Kurangi jumlah soal per komposisi atau ringkas cakupan materi.';

    public function __construct(#[\SensitiveParameter] private string $key, private string $model, private int $timeout = 35) {}

    /** @param array<string, mixed> $schema */
    public function complete(string $name, string $instructions, string $input, array $schema, int $maxTokens): ProviderOutput
    {
        $response = ProviderRequest::post(Http::withHeaders([
            'x-api-key' => $this->key,
            'anthropic-version' => self::ApiVersion,
        ]), 'https://api.anthropic.com/v1/messages', [
            'model' => $this->model,
            'max_tokens' => $maxTokens,
            'system' => $instructions,
            'messages' => [['role' => 'user', 'content' => $input]],
            'output_config' => ['format' => ['type' => 'json_schema', 'schema' => $schema]],
        ], $this->timeout);

        $failure = match ($response->json('stop_reason')) {
            'end_turn' => null,
            'max_tokens' => new ProviderFailure('output_truncated', self::OutputLimitMessage),
            'refusal' => new ProviderFailure('refusal', 'Claude menolak permintaan. Periksa topik, instruksi, dan referensi yang dikirim.'),
            'model_context_window_exceeded' => new ProviderFailure('context_limit', 'Cakupan materi dan referensi melebihi batas konteks Claude. Gunakan referensi yang lebih ringkas.'),
            default => new ProviderFailure('incomplete_response', 'Claude menghentikan respons sebelum hasil lengkap. Coba lagi.'),
        };
        if ($failure !== null) {
            throw $failure;
        }

        $text = '';
        foreach ((array) $response->json('content') as $block) {
            if (is_array($block) && ($block['type'] ?? null) === 'text' && is_string($block['text'] ?? null)) {
                $text .= $block['text'];
            }
        }

        return ProviderOutput::fromResponse(
            $response,
            $text,
            $response->json('usage.input_tokens'),
            $response->json('usage.output_tokens'),
        );
    }
}
