<?php

namespace Database\Seeders;

use App\Models\Organization;
use Illuminate\Database\Seeder;

class DemoQuestionBankSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $organization = Organization::query()->where('slug', 'sekolah-demo')->firstOrFail();
        $tag = $organization->tags()->firstOrCreate(['slug' => 'latihan'], ['name' => 'Latihan']);
        $organization->questions()->where('name', 'Contoh draf esai')->first()
            ?->tags()->syncWithPivotValues([$tag->id], ['organization_id' => $organization->id], detaching: false);
    }
}
