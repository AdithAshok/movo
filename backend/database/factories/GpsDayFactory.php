<?php

namespace Database\Factories;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Telemetry\Models\GpsDay;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<GpsDay> */
class GpsDayFactory extends Factory
{
    protected $model = GpsDay::class;

    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'date' => now()->subYear()->subDays(fake()->unique()->numberBetween(1, 999))->toDateString(),
            'totals' => ['km' => 42.5, 'km_no_duty' => 0.0, 'moving' => 70, 'idle' => 10, 'parked' => 1360, 'no_data' => 0, 'max_speed' => 64, 'overspeeds' => 0, 'trips' => 2, 'speed_limit' => 80],
        ];
    }
}
