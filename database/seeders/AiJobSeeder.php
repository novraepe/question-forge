<?php

namespace Database\Seeders;

use App\Models\AiJob;
use App\Models\OrganizationRole;
use App\Models\OrganizationUser;
use Illuminate\Database\Seeder;

class AiJobSeeder extends Seeder
{
    public function run(): void
    {
        $membership = OrganizationUser::query()->where('role', OrganizationRole::Teacher)->first();

        if ($membership !== null) {
            AiJob::factory()->for($membership->organization)->create([
                'user_id' => $membership->user_id,
                'status' => 'cancelled',
                'finished_at' => now(),
            ]);
        }
    }
}
