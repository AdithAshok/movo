<?php

namespace Database\Factories;

use App\Domain\Operations\Models\Duty;
use App\Domain\Telemetry\Models\TripShare;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<TripShare> */
class TripShareFactory extends Factory
{
    protected $model = TripShare::class;

    public function definition(): array
    {
        return ['duty_id' => Duty::factory(), 'token_hash' => hash('sha256', Str::random(43)), 'expires_at' => now()->addDay()];
    }
}
