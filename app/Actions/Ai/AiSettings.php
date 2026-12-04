<?php

namespace App\Actions\Ai;

use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class AiSettings
{
    public const string Assistant = 'assistant';

    public const string DocumentImport = 'document_import';

    public const array Providers = ['openai', 'anthropic', 'openai_compatible'];

    public const string AssistantDestinationHelp = 'Gunakan URL HTTPS atau alamat HTTP loopback yang disetujui operator server.';

    /** @return array<string, mixed> */
    public function get(string $section, bool $serverOnly = false): array
    {
        $defaults = $this->defaults($section);

        return $serverOnly
            ? $defaults
            : $this->effective($section, $defaults, $this->overrides(DB::table('ai_settings')->where('section', $section)->value('overrides')));
    }

    /** @return array<string, mixed> */
    public function forPage(string $section): array
    {
        $overrides = $this->overrides(DB::table('ai_settings')->where('section', $section)->value('overrides'));
        $effective = $this->effective($section, $this->defaults($section), $overrides);

        return [
            ...Arr::except($effective, ['key']),
            'has_key' => $this->hasKey($effective),
            'overridden' => $overrides !== [],
        ];
    }

    /** @param array<string, mixed> $input */
    public function save(string $section, User $actor, #[SensitiveParameter] array $input): void
    {
        $key = Arr::pull($input, 'api_key');
        foreach (['daily_organization_jobs', 'daily_user_jobs', 'retention_days'] as $field) {
            if (isset($input[$field])) {
                $input[$field] = (int) $input[$field];
            }
        }
        $defaults = $this->defaults($section);
        $endpoint = $this->endpoint($section, $input);
        if ($endpoint === null || ($this->usesCustomEndpoint($section, $input) && ! $this->isAllowed($endpoint))) {
            $field = $section === self::Assistant ? 'base_url' : 'url';
            throw ValidationException::withMessages([$field => $section === self::Assistant
                ? self::AssistantDestinationHelp
                : 'Gunakan URL HTTPS pada host dan port yang disetujui operator server.']);
        }

        DB::transaction(function () use ($section, $actor, $input, $key, $defaults, $endpoint): void {
            $query = DB::table('ai_settings')->where('section', $section);
            $row = (clone $query)->lockForUpdate()->firstOrFail();
            $overrides = $this->overrides($row->overrides);
            $previous = $this->effective($section, $defaults, $overrides);
            if ($key === null && ($endpoint !== $this->endpoint($section, $previous)
                || ($input['provider'] ?? null) !== ($previous['provider'] ?? null) || ! $this->hasKey($previous))) {
                throw ValidationException::withMessages(['api_key' => 'Masukkan kunci API untuk tujuan ini.']);
            }

            $stored = $input;
            $storedKey = $key ?? $overrides['key'] ?? null;
            if ($storedKey !== null) {
                $stored['key'] = $storedKey;
            }
            $query->update([
                'overrides' => Crypt::encryptString(json_encode($stored, JSON_THROW_ON_ERROR)),
                'updated_by' => $actor->id,
                'updated_at' => now(),
            ]);
        }, attempts: 3);

        Log::info('ai_settings.updated', ['section' => $section, 'user_id' => $actor->id]);
    }

    public function reset(string $section, User $actor): void
    {
        DB::table('ai_settings')->where('section', $section)->update([
            'overrides' => null, 'updated_by' => $actor->id, 'updated_at' => now(),
        ]);

        Log::info('ai_settings.reset', ['section' => $section, 'user_id' => $actor->id]);
    }

    /** @param array<string, mixed> $configuration */
    public function fingerprint(string $section, #[SensitiveParameter] array $configuration): ?string
    {
        $endpoint = $this->endpoint($section, $configuration);
        $model = $configuration['model'] ?? null;
        if ($endpoint === null || ! is_string($model) || trim($model) === '' || strlen($model) > 255 || ! $this->hasKey($configuration)) {
            return null;
        }

        return hash('sha256', json_encode([$configuration['provider'] ?? null, $endpoint, $model], JSON_THROW_ON_ERROR));
    }

    /** @param array<string, mixed> $configuration */
    public function endpoint(string $section, #[SensitiveParameter] array $configuration): ?string
    {
        if ($section === self::DocumentImport) {
            $url = $configuration['url'] ?? null;

            return is_string($url) && $this->origin($url) !== null ? $url : null;
        }

        $url = $configuration['base_url'] ?? null;

        return match ($configuration['provider'] ?? null) {
            'openai' => 'https://api.openai.com/v1/chat/completions',
            'anthropic' => 'https://api.anthropic.com/v1/messages',
            'openai_compatible' => is_string($url) && ($this->origin($url) !== null || $this->isApprovedLoopback($url))
                ? rtrim($url, '/').'/chat/completions'
                : null,
            default => null,
        };
    }

    /** @return array<string, mixed> */
    private function defaults(string $section): array
    {
        return $section === self::Assistant
            ? Arr::except(config()->array('ai-assistant'), ['allowed_origins', 'reference_pdftotext'])
            : config()->array('document-import.ai');
    }

    /**
     * @param  array<string, mixed>  $defaults
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function effective(string $section, #[SensitiveParameter] array $defaults, #[SensitiveParameter] array $overrides): array
    {
        $effective = [...$defaults, ...$overrides];
        if ($overrides === []) {
            return $effective;
        }

        $endpoint = $this->endpoint($section, $effective);
        if ((! isset($overrides['key']) && ($endpoint !== $this->endpoint($section, $defaults)
            || ($effective['provider'] ?? null) !== ($defaults['provider'] ?? null)))
            || ($this->usesCustomEndpoint($section, $effective) && ($endpoint === null || ! $this->isAllowed($endpoint)))) {
            $effective['key'] = null;
        }

        return $effective;
    }

    /** @return array<string, mixed> */
    private function overrides(?string $encrypted): array
    {
        return $encrypted === null ? [] : json_decode(Crypt::decryptString($encrypted), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed> $configuration */
    public function hasKey(#[SensitiveParameter] array $configuration): bool
    {
        $key = $configuration['key'] ?? null;

        return is_string($key) && trim($key) !== '' && preg_match('/[\r\n]/', $key) === 0;
    }

    /** @param array<string, mixed> $configuration */
    public function allowsAssistantDestination(#[SensitiveParameter] array $configuration): bool
    {
        $endpoint = $this->endpoint(self::Assistant, $configuration);

        return $endpoint !== null && (! $this->usesCustomEndpoint(self::Assistant, $configuration) || $this->isAllowed($endpoint));
    }

    /** @param array<string, mixed> $configuration */
    private function usesCustomEndpoint(string $section, #[SensitiveParameter] array $configuration): bool
    {
        return $section === self::DocumentImport || ($configuration['provider'] ?? null) === 'openai_compatible';
    }

    private function isAllowed(string $url): bool
    {
        if ($this->isApprovedLoopback($url)) {
            return true;
        }
        $origins = [
            ...config()->array('ai-assistant.allowed_origins'),
            config('ai-assistant.base_url'),
            config('document-import.ai.url'),
        ];

        return in_array($this->origin($url), array_filter(array_map($this->origin(...), $origins)), true);
    }

    private function isApprovedLoopback(string $url): bool
    {
        $origin = $this->origin($url, allowLoopbackHttp: true);
        if ($origin === null || ! str_starts_with($origin, 'http://')) {
            return false;
        }

        return array_any(config()->array('ai-assistant.allowed_origins'),
            fn (mixed $allowed): bool => $this->origin($allowed, allowLoopbackHttp: true) === $origin);
    }

    private function origin(mixed $url, bool $allowLoopbackHttp = false): ?string
    {
        if (! is_string($url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $parts = parse_url($url);
        if ($parts === false || ! isset($parts['scheme'], $parts['host'])
            || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($parts)) !== []) {
            return null;
        }

        $scheme = $parts['scheme'];
        $host = strtolower($parts['host']);
        if ($scheme === 'http' && $allowLoopbackHttp && in_array($host, ['127.0.0.1', '[::1]'], true)) {
            return 'http://'.$host.':'.($parts['port'] ?? 80);
        }

        return $scheme === 'https' ? 'https://'.$host.':'.($parts['port'] ?? 443) : null;
    }
}
