<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\OrganizationRole;
use App\Models\Question;
use Illuminate\Database\Seeder;

class DemoQuestionSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $organization = Organization::query()->where('slug', 'sekolah-demo')->firstOrFail();
        $administrator = $organization->memberships()->where('role', OrganizationRole::Administrator)->firstOrFail();

        if (! $organization->questions()->where('name', 'Contoh draf esai')->exists()) {
            Question::factory()->for($organization)->create([
                'created_by' => $administrator->user_id,
                'name' => 'Contoh draf esai',
                'content_json' => [
                    'type' => 'doc',
                    'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Jelaskan perbedaan bilangan genap dan ganjil.']]]],
                ],
                'question_text' => '<p>Jelaskan perbedaan bilangan genap dan ganjil.</p>',
            ]);
        }
    }
}
