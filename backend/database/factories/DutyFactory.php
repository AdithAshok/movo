<?php

namespace Database\Factories;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Operations\Models\Duty;
use App\Domain\People\Models\Driver;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Duty> */
class DutyFactory extends Factory
{
    protected $model = Duty::class;

    public function definition(): array
    {
        return [
            'number' => 'DS/TEST/'.fake()->unique()->numerify('####'),
            'vehicle_id' => Vehicle::factory(),
            'driver_id' => Driver::factory(),
            'status' => 'assigned',
            'planned_start_at' => now('Asia/Kolkata')->addDays(10)->setTime(6, 0)->utc(),
            'planned_end_at' => now('Asia/Kolkata')->addDays(12)->setTime(20, 0)->utc(),
        ];
    }
}
