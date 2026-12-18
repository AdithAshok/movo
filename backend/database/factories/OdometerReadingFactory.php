<?php

namespace Database\Factories;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Operations\Models\OdometerReading;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<OdometerReading> */
class OdometerReadingFactory extends Factory
{
    protected $model = OdometerReading::class;

    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'reading_km' => 48213,
            'read_at' => now(),
            'source' => 'manual',
        ];
    }
}
