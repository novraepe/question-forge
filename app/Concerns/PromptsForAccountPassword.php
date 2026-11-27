<?php

namespace App\Concerns;

use Illuminate\Validation\ValidationException;

trait PromptsForAccountPassword
{
    /** @return array{password: string, password_confirmation: string} */
    protected function promptForAccountPassword(): array
    {
        if (! $this->input->isInteractive()) {
            throw ValidationException::withMessages([
                'password' => 'Jalankan perintah ini melalui terminal interaktif untuk memasukkan kata sandi.',
            ]);
        }

        return [
            'password' => (string) $this->secret('Kata sandi baru', fallback: false),
            'password_confirmation' => (string) $this->secret('Ulangi kata sandi baru', fallback: false),
        ];
    }
}
