<?php

namespace App\Actions\Ai\Providers;

use App\Actions\Ai\AiSettings;
use SensitiveParameter;

class AiProviders
{
    public function __construct(private AiSettings $settings) {}

    /**
     * @param  array<string, mixed>|null  $configuration
     * @return array{provider: string, model: string}|null
     */
    public function configured(#[SensitiveParameter] ?array $configuration = null): ?array
    {
        $configuration ??= $this->settings->get(AiSettings::Assistant);
        if ($this->settings->fingerprint(AiSettings::Assistant, $configuration) === null) {
            return null;
        }

        return ['provider' => (string) $configuration['provider'], 'model' => (string) $configuration['model']];
    }

    public function resolve(string $provider, string $model, ?string $destination = null, bool $serverOnly = false): AiProvider
    {
        $configuration = $this->settings->get(AiSettings::Assistant, $serverOnly);
        if ($destination !== null && $destination !== $this->settings->fingerprint(AiSettings::Assistant, $configuration)) {
            throw new ProviderFailure('configuration_changed', 'Tujuan AI telah berubah. Buat permintaan baru.');
        }

        if ($this->configured($configuration) !== ['provider' => $provider, 'model' => $model]) {
            throw new ProviderFailure('not_configured', 'Konfigurasi provider AI berubah atau belum lengkap.');
        }

        $key = (string) $configuration['key'];

        return $provider === 'anthropic'
            ? new AnthropicProvider($key, $model)
            : new ChatCompletionsProvider((string) $this->settings->endpoint(AiSettings::Assistant, $configuration), $key, $model);
    }
}
