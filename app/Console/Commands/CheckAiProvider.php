<?php

namespace App\Console\Commands;

use App\Actions\Ai\AiOutput;
use App\Actions\Ai\Providers\AiProviders;
use App\Actions\Ai\Providers\ProviderFailure;
use Illuminate\Console\Command;

class CheckAiProvider extends Command
{
    protected $signature = 'questionforge:ai:check {--live : Send a small synthetic request to the provider}';

    protected $description = 'Check the AI provider configuration and optionally make a live structured request';

    public function handle(AiProviders $providers, AiOutput $output): int
    {
        $configured = $providers->configured();

        if ($configured === null) {
            $this->error('Konfigurasi provider AI belum lengkap atau tidak valid.');

            return self::FAILURE;
        }

        $this->info("Provider {$configured['provider']} · Model {$configured['model']}");

        if ($this->option('live')) {
            try {
                $schema = ['type' => 'object', 'properties' => ['ok' => ['type' => 'boolean']], 'required' => ['ok'], 'additionalProperties' => false];
                $probe = $providers->resolve($configured['provider'], $configured['model'])->complete(
                    'questionforge_health_v1', 'Return true in the ok field.', '{}', $schema, 256,
                );

                if ($output->decode($probe->text, $schema)['ok'] !== true) {
                    $this->error('Provider mengembalikan hasil uji yang tidak valid.');

                    return self::FAILURE;
                }
            } catch (ProviderFailure $error) {
                $this->error($error->getMessage());

                return self::FAILURE;
            }

            $this->info('Uji koneksi dan keluaran terstruktur berhasil.');
        }

        return self::SUCCESS;
    }
}
