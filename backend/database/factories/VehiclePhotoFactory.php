<?php

namespace Database\Factories;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Models\VehiclePhoto;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<VehiclePhoto> */
class VehiclePhotoFactory extends Factory
{
    protected $model = VehiclePhoto::class;

    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'path' => 'test/'.Str::uuid().'.jpg',
            'size' => 1024,
        ];
    }
}
