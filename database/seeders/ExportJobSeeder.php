<?php

namespace Database\Seeders;

use App\Models\ExportJob;
use App\Models\OrganizationRole;
use App\Models\OrganizationUser;
use Illuminate\Database\Seeder;

class ExportJobSeeder extends Seeder
{
    public function run(): void
    {
        $membership = OrganizationUser::query()->where('role', OrganizationRole::Teacher)->first();

        if ($membership !== null) {
            ExportJob::factory()->for($membership->organization)->create([
                'requested_by' => $membership->user_id,
                'status' => 'expired',
            ]);
        }
    }
}
