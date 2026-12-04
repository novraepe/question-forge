<?php

namespace App\Actions\Ai\Providers;

use App\Actions\Ai\AiOutput;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;

class AiProviderDiagnostics
{
    private const int DiscoveryTimeout = 30;

    private const int ProbeTimeout = 12;

    public function __construct(private AiProviders $providers, private AiOutput $output) {}

    /** @param array{provider: string, base_url: string|null, key: string} $configuration
     * @return array{models: list<array{id: string, label: string}>, next_cursor: string|null}
     */
    public function discover(#[SensitiveParameter] array $configuration, ?string $cursor): array
    {
        $provider = $configuration['provider'];
        $anthropic = $provider === 'anthropic';
        $url = match ($provider) {
            'openai' => 'https://api.openai.com/v1/models',
            'anthropic' => 'https://api.anthropic.com/v1/models',
            default => rtrim((string) $configuration['base_url'], '/').'/models',
        };
        $request = $anthropic
            ? Http::withHeaders(['x-api-key' => $configuration['key'], 'anthropic-version' => AnthropicProvider::ApiVersion])
            : Http::withToken($configuration['key']);
        $query = $anthropic ? ['limit' => 100, ...($cursor === null ? [] : ['after_id' => $cursor])] : [];
        try {
            $response = ProviderRequest::get($request, $url, $query, self::DiscoveryTimeout);
        } catch (ProviderFailure $error) {
            if ($error->reason === 'request_rejected') {
                throw new ProviderFailure('catalog_unavailable', 'Daftar model tidak tersedia. Masukkan ID model secara manual.');
            }

            throw $error;
        }
        $entries = $response->json('data');
        if (! is_array($entries) || ! array_is_list($entries)) {
            throw new ProviderFailure('catalog_unavailable', 'Format daftar model tidak didukung. Masukkan ID model secara manual.');
        }

        $models = [];
        foreach ($entries as $entry) {
            $id = $entry['id'] ?? null;
            if (! is_string($id) || $id === '' || strlen($id) > 255 || preg_match('/[\p{Cc}\s]/u', $id) !== 0) {
                continue;
            }

            $label = $entry['display_name'] ?? null;
            $models[$id] = ['id' => $id, 'label' => is_string($label) && $label !== '' ? mb_substr($label, 0, 255) : $id];
        }

        $next = $anthropic && $response->json('has_more') === true ? $response->json('last_id') : null;

        return ['models' => array_values($models), 'next_cursor' => is_string($next) && $next !== $cursor ? $next : null];
    }

    /** @param array<string, mixed> $configuration */
    public function probe(#[SensitiveParameter] array $configuration, string $model): int
    {
        $started = hrtime(true);
        $schema = ['type' => 'object', 'properties' => ['ok' => ['type' => 'boolean']], 'required' => ['ok'], 'additionalProperties' => false];
        $result = $this->providers->forConfiguration($configuration, $model, self::ProbeTimeout)->complete(
            'questionforge_health_v1', 'Return true in the ok field.', '{}', $schema, 1024,
        );

        if ($this->output->decode($result->text, $schema)['ok'] !== true) {
            throw new ProviderFailure('invalid_schema', 'Provider mengembalikan hasil uji terstruktur yang tidak valid.');
        }

        return (int) round((hrtime(true) - $started) / 1_000_000);
    }
}
