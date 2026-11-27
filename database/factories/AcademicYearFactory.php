<?php

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AcademicYear> */
class AcademicYearFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $year = fake()->numberBetween(2010, 2050);

        return [
            'organization_id' => Organization::factory(),
            'name' => $year.'/'.($year + 1),
            'starts_on' => $year.'-07-01',
            'ends_on' => ($year + 1).'-06-30',
            'is_active' => true,
        ];
    }
}
