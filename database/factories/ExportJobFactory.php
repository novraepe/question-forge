<?php

namespace Database\Factories;

use App\Actions\MoodleExport\WriteMoodleXml;
use App\Models\ExportJob;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ExportJob> */
class ExportJobFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'requested_by' => User::factory(),
            'format' => 'moodle_xml',
            'mode' => 'selection',
            'selection' => [],
            'disk' => 'local',
            'status' => 'queued',
            'question_count' => 0,
            'exporter_version' => WriteMoodleXml::Version,
        ];
    }
}
