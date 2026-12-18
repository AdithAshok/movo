<?php

namespace Database\Factories;

use App\Domain\People\Models\Driver;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Driver> */
class DriverFactory extends Factory
{
    protected $model = Driver::class;

    public function definition(): array
    {
        return [
            'name' => fake()->firstName().' '.fake()->lastName(),
            'phone' => '+919'.fake()->unique()->numerify('#########'),
            'licence_no' => 'KL07'.fake()->unique()->numerify('###########'),
            'licence_class' => 'LMV-TR',
            'licence_expiry' => now()->addYears(3)->toDateString(),
        ];
    }
}
