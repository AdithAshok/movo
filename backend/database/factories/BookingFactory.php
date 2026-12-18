<?php

namespace Database\Factories;

use App\Domain\Bookings\Models\Booking;
use App\Domain\Parties\Models\Party;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Booking> */
class BookingFactory extends Factory
{
    protected $model = Booking::class;

    public function definition(): array
    {
        return [
            'number' => 'BK/TEST/'.fake()->unique()->numerify('####'),
            'party_id' => Party::factory(),
            'status' => 'enquiry',
            // 06:00 and 20:00 in India, stored in UTC like real bookings.
            'pickup_at' => now('Asia/Kolkata')->addDays(10)->setTime(6, 0)->utc(),
            'return_at' => now('Asia/Kolkata')->addDays(12)->setTime(20, 0)->utc(),
            'pickup_location' => 'Kochi Airport',
            'drop_location' => 'Kochi Airport',
            'passengers' => 8,
        ];
    }
}
