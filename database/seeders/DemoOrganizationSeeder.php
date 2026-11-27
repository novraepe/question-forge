<?php

namespace Database\Seeders;

use App\Actions\Organizations\CreateOrganizationWithAdministrator;
use App\Models\Organization;
use Illuminate\Database\Seeder;

class DemoOrganizationSeeder extends Seeder
{
    public function run(CreateOrganizationWithAdministrator $createOrganization): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $organization = Organization::query()->where('slug', 'sekolah-demo')->first()
            ?? $createOrganization->handle('Sekolah Demo', 'sekolah-demo', 'test@example.com');

        $organization->academicYears()->firstOrCreate(['name' => '2026/2027'], [
            'starts_on' => '2026-07-01',
            'ends_on' => '2027-06-30',
        ]);
        $organization->subjects()->firstOrCreate(['name' => 'Matematika'], ['code' => 'MAT']);

        $parent = $organization->categories()->firstOrCreate(['name' => 'Matematika', 'parent_id' => null]);
        $organization->categories()->firstOrCreate(['name' => 'Aritmetika', 'parent_id' => $parent->id]);
    }
}
