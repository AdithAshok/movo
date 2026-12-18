<?php

namespace Database\Factories;

use App\Domain\Operations\Models\Duty;
use App\Domain\Operations\Models\DutyInspection;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DutyInspection> */
class DutyInspectionFactory extends Factory
{
    protected $model = DutyInspection::class;

    public function definition(): array
    {
        return [
            'duty_id' => Duty::factory(),
            'stage' => 'start',
            'items' => array_fill_keys(array_keys(config('inspection.items')), 'ok'),
            'problems' => 0,
        ];
    }
}
