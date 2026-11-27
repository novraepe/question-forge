<?php

namespace App\Actions\Ai\Providers;

interface AiProvider
{
    /** @param array<string, mixed> $schema */
    public function complete(string $name, string $instructions, string $input, array $schema, int $maxTokens): ProviderOutput;
}
