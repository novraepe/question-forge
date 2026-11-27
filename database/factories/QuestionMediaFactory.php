<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\QuestionMedia;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<QuestionMedia> */
class QuestionMediaFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'uploaded_by' => User::factory(),
            'disk' => 'local',
            'path' => 'question-media/'.Str::random(40).'.png',
            'original_name' => 'sample.png',
            'mime_type' => 'image/png',
            'size_bytes' => 1024,
            'checksum' => hash('sha256', 'sample'),
        ];
    }
}
