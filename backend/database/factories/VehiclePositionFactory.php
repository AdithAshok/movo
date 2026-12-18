<?php

namespace Database\Factories;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Telemetry\Models\VehiclePosition;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<VehiclePosition> */
class VehiclePositionFactory extends Factory
{
    protected $model = VehiclePosition::class;

    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'fixed_at' => now()->subMinutes(fake()->unique()->numberBetween(1, 99999)),
            'latitude' => 11.666262,
            'longitude' => 75.730284,
            'speed_kmh' => 0,
            'heading' => 0,
            'ignition' => false,
            'device_km' => 367.774,
        ];
    }
}
