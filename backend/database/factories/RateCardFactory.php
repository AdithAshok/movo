<?php

namespace Database\Factories;

use App\Domain\Bookings\Models\RateCard;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RateCard> */
class RateCardFactory extends Factory
{
    protected $model = RateCard::class;

    /** Wenza's tariff: ₹4,000 including 100 km, ₹23 per extra km. */
    public function definition(): array
    {
        return [
            'name' => 'Standard',
            'basis' => 'trip',
            'base_minor' => 400000,
            'included_km' => 100,
            'extra_km_minor' => 2300,
            'driver_bata_minor' => 50000,
            'night_halt_minor' => 30000,
        ];
    }
}
