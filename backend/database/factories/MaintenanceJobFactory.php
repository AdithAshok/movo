<?php

namespace Database\Factories;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Maintenance\Models\MaintenanceJob;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MaintenanceJob> */
class MaintenanceJobFactory extends Factory
{
    protected $model = MaintenanceJob::class;

    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'started_on' => now('Asia/Kolkata')->toDateString(),
            'finished_on' => now('Asia/Kolkata')->toDateString(),
            'done_items' => ['Service'],
        ];
    }
}
