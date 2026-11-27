<?php

namespace Database\Factories;

use App\Actions\DocumentImport\ParseDocument;
use App\Models\ImportBatch;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ImportBatch>
 */
class ImportBatchFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'uploaded_by' => User::factory(),
            'disk' => 'local',
            'file_path' => 'question-imports/sources/'.fake()->uuid().'.rtf',
            'original_filename' => 'contoh-soal.rtf',
            'file_type' => 'rtf',
            'status' => 'queued',
            'generation' => 1,
            'ai_allowed' => false,
            'parser_version' => ParseDocument::Version,
            'template_version' => '1',
        ];
    }
}
