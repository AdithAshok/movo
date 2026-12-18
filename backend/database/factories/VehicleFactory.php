<?php

namespace Database\Factories;

use App\Domain\Fleet\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Vehicle> */
class VehicleFactory extends Factory
{
    protected $model = Vehicle::class;

    public function definition(): array
    {
        return [
            'registration_no' => 'KL'.fake()->unique()->numerify('##').strtoupper(fake()->lexify('??')).fake()->numerify('####'),
            'make' => 'Tata',
            'model' => 'Winger',
            'variant' => '9+D',
            'manufacture_year' => 2023,
            'category' => 'van',
            'seating_capacity' => 9,
            'fuel_type' => 'diesel',
        ];
    }
}
