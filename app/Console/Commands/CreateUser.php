<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateUser extends Command
{
    protected $signature = 'questionforge:user:create {name : Full name} {email : Email address}';

    protected $description = 'Provision an account that sets its password through password reset';

    public function handle(): int
    {
        $name = trim((string) $this->argument('name'));
        $email = Str::lower(trim((string) $this->argument('email')));

        try {
            Validator::validate(
                ['name' => $name, 'email' => $email],
                ['name' => 'required|string|max:255', 'email' => 'required|email|max:255'],
            );

            User::query()->create(['name' => $name, 'email' => $email, 'password' => Str::random(64)]);
        } catch (ValidationException $exception) {
            foreach ($exception->validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        } catch (UniqueConstraintViolationException) {
            $this->error('Akun dengan email ini sudah terdaftar.');

            return self::FAILURE;
        }

        $this->info('Akun dibuat. Pengguna dapat mengatur kata sandi melalui halaman Lupa Kata Sandi.');

        return self::SUCCESS;
    }
}
