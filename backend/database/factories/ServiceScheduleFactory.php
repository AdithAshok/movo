<?php

namespace Database\Factories;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Maintenance\Models\ServiceSchedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ServiceSchedule> */
class ServiceScheduleFactory extends Factory
{
    protected $model = ServiceSchedule::class;

    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'label' => 'Service '.fake()->unique()->numberBetween(1, 99999),
            'every_km' => 15000,
            'every_months' => 12,
        ];
    }
}
