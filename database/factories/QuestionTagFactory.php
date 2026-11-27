<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\QuestionTag;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<QuestionTag> */
class QuestionTagFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $name = fake()->word().' '.fake()->word();

        return ['organization_id' => Organization::factory(), 'name' => $name, 'slug' => Str::slug($name).'-'.Str::lower(Str::random(6))];
    }
}
