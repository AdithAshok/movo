<?php

namespace App\Domain\Bookings;

use App\Support\Money;

/**
 * Turns a tariff and a trip estimate into quote lines. Pure arithmetic in paise: no database,
 * no rounding. Toll, parking and permits are billed at actuals and are not part of the quote.
 */
final class QuoteCalculator
{
    /**
     * @param  array{basis: string, base_minor: int, included_km: int, extra_km_minor: int, estimated_km: int,
     *   days: int, nights: int, driver_bata_minor: int, night_halt_minor: int, permit_minor: int, discount_minor: int}  $in
     * @return array{lines: list<array{label: string, detail: string, amount_minor: int}>, total_minor: int}
     */
    public static function calculate(array $in): array
    {
        $perDay = $in['basis'] === 'day';
        $units = $perDay ? max(1, $in['days']) : 1;
        $includedKm = $in['included_km'] * $units;
        $extraKm = max(0, $in['estimated_km'] - $includedKm);

        $lines = [[
            'label' => $perDay ? 'Day rate' : 'Package fare',
            'detail' => ($perDay ? "{$units} day".($units === 1 ? '' : 's').' × '.Money::format($in['base_minor']).', ' : '')
                ."includes {$includedKm} km",
            'amount_minor' => $units * $in['base_minor'],
        ]];

        if ($extraKm > 0) {
            $lines[] = ['label' => 'Extra km', 'detail' => "{$extraKm} km × ".Money::format($in['extra_km_minor']), 'amount_minor' => $extraKm * $in['extra_km_minor']];
        }
        if ($in['driver_bata_minor'] > 0 && $in['days'] > 0) {
            $lines[] = ['label' => 'Driver bata', 'detail' => "{$in['days']} day".($in['days'] === 1 ? '' : 's').' × '.Money::format($in['driver_bata_minor']), 'amount_minor' => $in['days'] * $in['driver_bata_minor']];
        }
        if ($in['night_halt_minor'] > 0 && $in['nights'] > 0) {
            $lines[] = ['label' => 'Night halt', 'detail' => "{$in['nights']} night".($in['nights'] === 1 ? '' : 's').' × '.Money::format($in['night_halt_minor']), 'amount_minor' => $in['nights'] * $in['night_halt_minor']];
        }
        if ($in['permit_minor'] > 0) {
            $lines[] = ['label' => 'Interstate permit / border tax', 'detail' => 'Estimate', 'amount_minor' => $in['permit_minor']];
        }
        if ($in['discount_minor'] > 0) {
            $lines[] = ['label' => 'Discount', 'detail' => '', 'amount_minor' => -$in['discount_minor']];
        }

        return ['lines' => $lines, 'total_minor' => array_sum(array_column($lines, 'amount_minor'))];
    }
}
