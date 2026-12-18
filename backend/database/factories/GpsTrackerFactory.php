<?php

namespace Database\Factories;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Telemetry\Models\GpsTracker;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<GpsTracker> */
class GpsTrackerFactory extends Factory
{
    protected $model = GpsTracker::class;

    public function definition(): array
    {
        return ['vehicle_id' => Vehicle::factory(), 'provider' => 'navilap', 'credential' => fake()->bothify('KL##??####')];
    }
}
