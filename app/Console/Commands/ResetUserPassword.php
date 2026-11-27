<?php

namespace App\Console\Commands;

use App\Actions\Fortify\ResetUserPassword as ResetPassword;
use App\Concerns\PromptsForAccountPassword;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ResetUserPassword extends Command
{
    use PromptsForAccountPassword;

    protected $signature = 'questionforge:user:reset-password {email : Email address}';

    protected $description = 'Set a new password for an existing account';

    public function handle(ResetPassword $resetPassword): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error('Akun dengan email ini belum terdaftar.');

            return self::FAILURE;
        }

        try {
            $resetPassword->reset($user, $this->promptForAccountPassword());
        } catch (ValidationException $exception) {
            foreach ($exception->validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $this->info('Kata sandi telah diperbarui.');

        return self::SUCCESS;
    }
}
