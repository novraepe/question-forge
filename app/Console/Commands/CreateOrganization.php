<?php

namespace App\Console\Commands;

use App\Actions\Organizations\CreateOrganizationWithAdministrator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateOrganization extends Command
{
    protected $signature = 'questionforge:organization:create
        {name : Organization name}
        {admin-email : Email of an existing user}
        {--slug= : Unique organization slug}';

    protected $description = 'Create an organization and assign its first administrator';

    public function handle(CreateOrganizationWithAdministrator $createOrganization): int
    {
        $name = trim((string) $this->argument('name'));
        $slug = (string) ($this->option('slug') ?? Str::slug($name));
        $email = Str::lower(trim((string) $this->argument('admin-email')));

        try {
            Validator::validate(
                ['name' => $name, 'slug' => $slug, 'email' => $email],
                ['name' => 'required|string|max:255', 'slug' => 'required|string|max:255|alpha_dash:ascii', 'email' => 'required|email|max:255'],
            );

            $organization = $createOrganization->handle($name, $slug, $email);
        } catch (ValidationException $exception) {
            foreach ($exception->validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $this->info("Organisasi {$organization->name} berhasil dibuat ({$organization->slug}).");

        return self::SUCCESS;
    }
}
