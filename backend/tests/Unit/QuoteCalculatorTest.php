<?php

namespace Tests\Unit;

use App\Domain\Bookings\QuoteCalculator;
use PHPUnit\Framework\TestCase;

class QuoteCalculatorTest extends TestCase
{
    /** Wenza's tariff: ₹4,000 package including 100 km, ₹23 per extra km. */
    private function wenza(array $overrides = []): array
    {
        return array_merge([
            'basis' => 'trip', 'base_minor' => 400000, 'included_km' => 100, 'extra_km_minor' => 2300,
            'estimated_km' => 100, 'days' => 1, 'nights' => 0, 'driver_bata_minor' => 0, 'night_halt_minor' => 0,
            'permit_minor' => 0, 'discount_minor' => 0,
        ], $overrides);
    }

    public function test_a_trip_within_the_included_km_is_the_base_fare(): void
    {
        $quote = QuoteCalculator::calculate($this->wenza(['estimated_km' => 80]));

        $this->assertSame(400000, $quote['total_minor']);
        $this->assertCount(1, $quote['lines']);
        $this->assertSame('includes 100 km', $quote['lines'][0]['detail']);
    }

    public function test_extra_km_is_charged_per_km_beyond_the_included_km(): void
    {
        $quote = QuoteCalculator::calculate($this->wenza(['estimated_km' => 352]));

        // 252 km × ₹23 = ₹5,796; total ₹9,796
        $this->assertSame(579600, $quote['lines'][1]['amount_minor']);
        $this->assertSame('252 km × ₹23.00', $quote['lines'][1]['detail']);
        $this->assertSame(979600, $quote['total_minor']);
    }

    public function test_per_day_basis_multiplies_the_fare_and_the_included_km(): void
    {
        $quote = QuoteCalculator::calculate($this->wenza(['basis' => 'day', 'days' => 3, 'estimated_km' => 450]));

        // 3 × ₹4,000 = ₹12,000 incl. 300 km; 150 km × ₹23 = ₹3,450
        $this->assertSame(1200000, $quote['lines'][0]['amount_minor']);
        $this->assertSame(345000, $quote['lines'][1]['amount_minor']);
        $this->assertSame(1545000, $quote['total_minor']);
    }

    public function test_extras_and_discount(): void
    {
        $quote = QuoteCalculator::calculate($this->wenza([
            'estimated_km' => 320, 'days' => 3, 'nights' => 2, 'driver_bata_minor' => 50000, 'night_halt_minor' => 30000,
            'permit_minor' => 150000, 'discount_minor' => 46000,
        ]));

        $this->assertSame(['Package fare', 'Extra km', 'Driver bata', 'Night halt', 'Interstate permit / border tax', 'Discount'], array_column($quote['lines'], 'label'));
        // 4,000 + 220×23 (5,060) + 3×500 + 2×300 + 1,500 − 460 = 12,200
        $this->assertSame(1220000, $quote['total_minor']);
        $this->assertSame(-46000, $quote['lines'][5]['amount_minor']);
    }
}
