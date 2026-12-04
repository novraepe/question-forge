<?php

namespace App\Actions\Ai\Providers;

use App\Actions\Ai\AiConnectionCatalog;
use App\Actions\Ai\AiSettings;
use SensitiveParameter;

class AiProviders
{
    public function __construct(private AiSettings $settings, private AiConnectionCatalog $catalog) {}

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

    public function resolve(string $provider, string $model, ?string $destination = null, bool $serverOnly = false, ?string $connectionId = null): AiProvider
    {
        $configuration = $connectionId === null
            ? $this->settings->get(AiSettings::Assistant, $serverOnly)
            : $this->catalog->configuration($connectionId, $model);
        if ($configuration === null) {
            throw new ProviderFailure('connection_unavailable', 'Koneksi atau model yang dipilih sudah tidak aktif. Buat permintaan baru.');
        }

        if ($destination !== null && $destination !== $this->settings->fingerprint(AiSettings::Assistant, $configuration)) {
            throw new ProviderFailure('configuration_changed', 'Tujuan AI telah berubah. Buat permintaan baru.');
        }

        if ($this->configured($configuration) !== ['provider' => $provider, 'model' => $model]) {
            throw new ProviderFailure('not_configured', 'Konfigurasi provider AI berubah atau belum lengkap.');
        }

        return $this->forConfiguration($configuration, $model);
    }

    /** @param array<string, mixed> $configuration */
    public function forConfiguration(#[SensitiveParameter] array $configuration, string $model, int $timeout = 35): AiProvider
    {
        $endpoint = $this->settings->endpoint(AiSettings::Assistant, $configuration);
        if ($endpoint === null || ! $this->settings->hasKey($configuration)) {
            throw new ProviderFailure('not_configured', 'Konfigurasi provider AI belum lengkap.');
        }

        $key = (string) $configuration['key'];

        return $configuration['provider'] === 'anthropic'
            ? new AnthropicProvider($key, $model, $timeout)
            : new ChatCompletionsProvider($endpoint, $key, $model, $timeout,
                includeSchemaInPrompt: $configuration['provider'] === 'openai_compatible' && str_starts_with($model, 'cx/'));
    }
}
