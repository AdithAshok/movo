<?php

namespace Database\Factories;

use App\Domain\Bookings\Models\Booking;
use App\Domain\Bookings\Models\Quotation;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Quotation> */
class QuotationFactory extends Factory
{
    protected $model = Quotation::class;

    public function definition(): array
    {
        return [
            'booking_id' => Booking::factory(),
            'version' => 1,
            'basis' => 'trip', 'base_minor' => 400000, 'included_km' => 100, 'extra_km_minor' => 2300,
            'estimated_km' => 100, 'days' => 3, 'nights' => 2,
            'lines' => [['label' => 'Package fare', 'detail' => 'includes 100 km', 'amount_minor' => 400000]],
            'total_minor' => 400000,
        ];
    }
}
