<?php

namespace Database\Factories;

use App\Domain\Telemetry\Models\Place;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Place> */
class PlaceFactory extends Factory
{
    protected $model = Place::class;

    public function definition(): array
    {
        return ['name' => fake()->city(), 'latitude' => 11.666262, 'longitude' => 75.730284, 'radius_m' => 300, 'is_base' => false];
    }
}
