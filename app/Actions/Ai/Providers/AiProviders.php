<?php

namespace App\Actions\Ai\Providers;

class AiProviders
{
    /** @return array{provider: string, model: string}|null */
    public function configured(): ?array
    {
        $provider = config('ai-assistant.provider');
        $model = config('ai-assistant.model');
        $key = config('ai-assistant.key');

        if (! is_string($provider) || ! is_string($model) || trim($model) === '' || strlen($model) > 255
            || ! is_string($key) || trim($key) === '' || preg_match('/[\r\n]/', $key) === 1
            || ! in_array($provider, ['openai', 'anthropic', 'openai_compatible'], true)
            || ($provider === 'openai_compatible' && $this->compatibleEndpoint() === null)) {
            return null;
        }

        return ['provider' => $provider, 'model' => $model];
    }

    public function resolve(string $provider, string $model): AiProvider
    {
        if ($this->configured() !== ['provider' => $provider, 'model' => $model]) {
            throw new ProviderFailure('not_configured', 'Konfigurasi provider AI berubah atau belum lengkap.');
        }

        $key = (string) config('ai-assistant.key');

        return match ($provider) {
            'anthropic' => new AnthropicProvider($key, $model),
            'openai_compatible' => new ChatCompletionsProvider((string) $this->compatibleEndpoint(), $key, $model),
            default => new ChatCompletionsProvider('https://api.openai.com/v1/chat/completions', $key, $model),
        };
    }

    private function compatibleEndpoint(): ?string
    {
        $url = config('ai-assistant.base_url');
        $parts = is_string($url) && filter_var($url, FILTER_VALIDATE_URL) !== false ? parse_url($url) : false;

        if (! is_string($url) || $parts === false || ($parts['scheme'] ?? null) !== 'https' || ! isset($parts['host'])
            || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($parts)) !== []) {
            return null;
        }

        return rtrim($url, '/').'/chat/completions';
    }
}
