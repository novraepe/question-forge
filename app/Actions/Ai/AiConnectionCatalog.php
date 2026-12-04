<?php

namespace App\Actions\Ai;

use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * @phpstan-type Connection array{name: string, provider: string, base_url: string|null, key: string, active: bool, models: list<string>}
 * @phpstan-type Selection array{connection_id: string, model: string}
 * @phpstan-type Catalog array{connections: array<string, Connection>, default: Selection|null}
 * @phpstan-type Choice array{connection_id: string, name: string, provider: string, model: string}
 */
class AiConnectionCatalog
{
    public const string Legacy = 'legacy';

    private const string Section = 'assistant_catalog';

    public function __construct(private AiSettings $settings) {}

    /** @return array{options: list<Choice>, default: Choice|null} */
    public function choices(): array
    {
        return $this->publicChoices($this->read());
    }

    /** @return array{connections: list<array<string, mixed>>, options: list<Choice>, default: Choice|null} */
    public function forPage(): array
    {
        $catalog = $this->read();
        $connections = [];
        foreach ($catalog['connections'] as $id => $connection) {
            $connections[] = [
                'id' => $id,
                ...Arr::except($connection, ['key']),
                'has_key' => $this->settings->hasKey($connection),
            ];
        }

        return ['connections' => $connections, ...$this->publicChoices($catalog)];
    }

    /**
     * @param  Selection|null  $selection
     * @param  array<string, mixed>  $legacy
     * @return array{choice: Choice, configuration: array<string, mixed>}|null
     */
    public function select(?array $selection, #[SensitiveParameter] array $legacy): ?array
    {
        $catalog = $this->read();
        if ($selection !== null) {
            return $this->selection($catalog, $selection, $legacy);
        }

        $default = $catalog['default'];
        if ($default !== null && ($configured = $this->selection($catalog, $default, $legacy)) !== null) {
            return $configured;
        }

        return is_string($legacy['model'] ?? null)
            ? $this->selection($catalog, ['connection_id' => self::Legacy, 'model' => $legacy['model']], $legacy)
            : null;
    }

    /** @return array<string, mixed>|null */
    public function configuration(string $connectionId, string $model): ?array
    {
        return $this->select(['connection_id' => $connectionId, 'model' => $model], [])['configuration'] ?? null;
    }

    /** @param array<string, mixed> $input
     * @return array{provider: string, base_url: string|null, key: string}
     */
    public function draft(#[SensitiveParameter] array $input, ?string $connectionId): array
    {
        $previous = $connectionId === self::Legacy
            ? $this->settings->get(AiSettings::Assistant)
            : $this->previous($this->read(), $connectionId);

        return $this->credentials($input, $previous);
    }

    /** @param array<string, mixed> $input */
    public function save(?string $connectionId, User $actor, #[SensitiveParameter] array $input): void
    {
        $id = $connectionId ?? strtolower((string) Str::ulid());

        DB::transaction(function () use ($connectionId, $actor, $input, $id): void {
            $catalog = $this->read(lock: true);
            $previous = $this->previous($catalog, $connectionId);
            $connection = [
                ...$this->credentials($input, $previous),
                'name' => $input['name'],
                'active' => (bool) $input['active'],
                'models' => $input['models'] ?? [],
            ];
            $catalog['connections'][$id] = $connection;
            $default = $catalog['default'];
            if ($default !== null && $default['connection_id'] === $id
                && (! $connection['active'] || ! in_array($default['model'], $connection['models'], true))) {
                $catalog['default'] = null;
            }

            $this->write($catalog, $actor);
        }, attempts: 3);

        Log::info('ai_catalog.connection_saved', ['connection_id' => $id, 'user_id' => $actor->id]);
    }

    /** @param Selection|null $selection */
    public function setDefault(?array $selection, User $actor): void
    {
        DB::transaction(function () use ($selection, $actor): void {
            $catalog = $this->read(lock: true);
            if ($selection !== null && $this->selection($catalog, $selection, $this->settings->get(AiSettings::Assistant)) === null) {
                throw ValidationException::withMessages(['model' => 'Pilih model AI yang masih aktif.']);
            }

            $catalog['default'] = $selection;
            $this->write($catalog, $actor);
        }, attempts: 3);

        Log::info('ai_catalog.default_saved', ['user_id' => $actor->id]);
    }

    /**
     * @param  Catalog  $catalog
     * @return array{options: list<Choice>, default: Choice|null}
     */
    private function publicChoices(#[SensitiveParameter] array $catalog): array
    {
        $legacy = $this->settings->get(AiSettings::Assistant);
        $legacyModel = $legacy['model'] ?? null;
        $fallback = is_string($legacyModel)
            ? $this->selection($catalog, ['connection_id' => self::Legacy, 'model' => $legacyModel], $legacy)['choice'] ?? null
            : null;
        $options = $fallback === null ? [] : [$fallback];
        $default = $catalog['default'];
        foreach ($catalog['connections'] as $id => $connection) {
            if (! $connection['active'] || ! $this->settings->allowsAssistantDestination($connection) || ! $this->settings->hasKey($connection)) {
                continue;
            }
            foreach ($connection['models'] as $model) {
                if (strlen($model) <= 255) {
                    $options[] = ['connection_id' => $id, 'name' => $connection['name'], 'provider' => $connection['provider'], 'model' => $model];
                }
            }
        }

        $selected = $default === null ? null : $this->selection($catalog, $default, $legacy);

        return ['options' => $options, 'default' => $selected['choice'] ?? $fallback];
    }

    /**
     * @param  Catalog  $catalog
     * @param  Selection  $selection
     * @param  array<string, mixed>  $legacy
     * @return array{choice: Choice, configuration: array<string, mixed>}|null
     */
    private function selection(#[SensitiveParameter] array $catalog, array $selection, #[SensitiveParameter] array $legacy): ?array
    {
        $id = $selection['connection_id'];
        $model = $selection['model'];
        if ($id === self::Legacy) {
            if (($legacy['model'] ?? null) !== $model) {
                return null;
            }
            $configuration = $legacy;
            $name = 'Koneksi bawaan';
        } else {
            $connection = $catalog['connections'][$id] ?? null;
            if ($connection === null || ! $connection['active'] || ! in_array($model, $connection['models'], true)
                || ! $this->settings->allowsAssistantDestination($connection)) {
                return null;
            }
            $configuration = [...$connection, 'model' => $model];
            $name = $connection['name'];
        }

        if ($this->settings->fingerprint(AiSettings::Assistant, $configuration) === null) {
            return null;
        }

        return [
            'choice' => ['connection_id' => $id, 'name' => $name, 'provider' => (string) $configuration['provider'], 'model' => $model],
            'configuration' => $configuration,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $previous
     * @return array{provider: string, base_url: string|null, key: string}
     */
    private function credentials(#[SensitiveParameter] array $input, #[SensitiveParameter] array $previous): array
    {
        $connection = [
            'provider' => $input['provider'],
            'base_url' => $input['base_url'] ?? null,
        ];
        if (! $this->settings->allowsAssistantDestination($connection)) {
            throw ValidationException::withMessages(['base_url' => AiSettings::AssistantDestinationHelp]);
        }

        $key = $input['api_key'] ?? null;
        if ($key === null && ($previous['provider'] ?? null) === $connection['provider']
            && $this->settings->endpoint(AiSettings::Assistant, $connection) === $this->settings->endpoint(AiSettings::Assistant, $previous)
            && $this->settings->hasKey($previous)) {
            $key = $previous['key'];
        }
        if ($key === null) {
            throw ValidationException::withMessages(['api_key' => 'Masukkan kunci API untuk tujuan ini.']);
        }

        return [...$connection, 'key' => $key];
    }

    /**
     * @param  Catalog  $catalog
     * @return array<string, mixed>
     */
    private function previous(#[SensitiveParameter] array $catalog, ?string $id): array
    {
        if ($id === null) {
            return [];
        }

        abort_unless(isset($catalog['connections'][$id]), 404);

        return $catalog['connections'][$id];
    }

    /** @return Catalog */
    private function read(bool $lock = false): array
    {
        $query = DB::table('ai_settings')->where('section', self::Section);
        $encrypted = $lock ? $query->lockForUpdate()->firstOrFail()->overrides : $query->value('overrides');

        return $encrypted === null
            ? ['connections' => [], 'default' => null]
            : json_decode(Crypt::decryptString($encrypted), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @param Catalog $catalog */
    private function write(#[SensitiveParameter] array $catalog, User $actor): void
    {
        DB::table('ai_settings')->where('section', self::Section)->update([
            'overrides' => Crypt::encryptString(json_encode($catalog, JSON_THROW_ON_ERROR)),
            'updated_by' => $actor->id,
            'updated_at' => now(),
        ]);
    }
}
