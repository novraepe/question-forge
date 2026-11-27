<?php

namespace App\Actions\Ai\Providers;

use Illuminate\Http\Client\Response;

final readonly class ProviderOutput
{
    public function __construct(
        public string $text,
        public ?int $inputTokens,
        public ?int $outputTokens,
        public int $latencyMs,
    ) {}

    public static function fromResponse(Response $response, mixed $text, mixed $inputTokens, mixed $outputTokens): self
    {
        if (! is_string($text) || $text === '' || strlen($text) > 96_000) {
            throw new ProviderFailure('invalid_response', 'Provider tidak mengembalikan hasil terstruktur.');
        }

        return new self(
            $text,
            is_int($inputTokens) && $inputTokens >= 0 ? $inputTokens : null,
            is_int($outputTokens) && $outputTokens >= 0 ? $outputTokens : null,
            (int) (($response->handlerStats()['total_time'] ?? 0) * 1000),
        );
    }
}
