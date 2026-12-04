<?php

namespace App\Console\Commands;

use App\Actions\Ai\AiConnectionCatalog;
use App\Actions\Ai\AiSettings;
use App\Actions\Ai\Providers\AiProviderDiagnostics;
use App\Actions\Ai\Providers\ProviderFailure;
use Illuminate\Console\Command;

class CheckAiProvider extends Command
{
    protected $signature = 'questionforge:ai:check {--live : Send a small synthetic request to the provider}';

    protected $description = 'Check the AI provider configuration and optionally make a live structured request';

    public function handle(AiSettings $settings, AiConnectionCatalog $catalog, AiProviderDiagnostics $diagnostics): int
    {
        $selected = $catalog->select(null, $settings->get(AiSettings::Assistant));
        if ($selected === null) {
            $this->error('Konfigurasi provider AI belum lengkap atau tidak valid.');

            return self::FAILURE;
        }

        $choice = $selected['choice'];
        $this->info("Provider {$choice['provider']} · Model {$choice['model']}");

        if ($this->option('live')) {
            try {
                $diagnostics->probe($selected['configuration'], $choice['model']);
            } catch (ProviderFailure $error) {
                $this->error($error->getMessage());

                return self::FAILURE;
            }

            $this->info('Uji koneksi dan keluaran terstruktur berhasil.');
        }

        return self::SUCCESS;
    }
}
