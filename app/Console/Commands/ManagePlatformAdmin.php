<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

#[Signature('questionforge:platform-admin {email : Email akun terdaftar} {--revoke : Cabut akses admin platform}')]
#[Description('Give or revoke platform administrator access for an existing account')]
class ManagePlatformAdmin extends Command
{
    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $user = User::query()->where('email', $email)->first();
        if ($user === null) {
            $this->error('Akun belum terdaftar.');

            return self::FAILURE;
        }

        $enabled = ! $this->option('revoke');
        $user->forceFill(['is_platform_admin' => $enabled])->save();
        Log::info('platform_admin.updated', ['user_id' => $user->id, 'enabled' => $enabled]);
        $this->info($enabled ? 'Akses admin platform diberikan.' : 'Akses admin platform dicabut.');

        return self::SUCCESS;
    }
}
