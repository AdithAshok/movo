<?php

namespace App\Support;

use App\Domain\Tenancy\CurrentOrganization;
use App\Support\Models\NumberSequence;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Gapless document numbers per organisation, series and financial year.
 * Call inside the same transaction that creates the document: if it rolls back, so does the number.
 */
final class Numbers
{
    /** "2026-27" for any date from 1 April 2026 to 31 March 2027 (start month from the organisation). */
    public static function financialYear(CarbonInterface $date, int $startMonth = 4): string
    {
        $start = $date->month >= $startMonth ? $date->year : $date->year - 1;

        return $start.'-'.substr((string) ($start + 1), -2);
    }

    /** e.g. next('BK', $pickupDate) → "BK/2026-27/0001". */
    public static function next(string $prefix, CarbonInterface $date): string
    {
        $organization = app(CurrentOrganization::class)->get();
        $year = self::financialYear($date, $organization->fy_start_month ?? 4);

        return "{$prefix}/{$year}/".str_pad((string) self::take("{$prefix}:{$year}"), 4, '0', STR_PAD_LEFT);
    }

    private static function take(string $series): int
    {
        return DB::transaction(function () use ($series) {
            $sequence = NumberSequence::where('series', $series)->lockForUpdate()->first();
            if (! $sequence) {
                try {
                    // Set next_number explicitly: a new model does not read the column default back.
                    $sequence = new NumberSequence(['series' => $series]);
                    $sequence->next_number = 1;
                    $sequence->save();
                } catch (UniqueConstraintViolationException) {
                    // Another request created the series first; take its row lock instead.
                    $sequence = NumberSequence::where('series', $series)->lockForUpdate()->firstOrFail();
                }
            }
            $number = $sequence->next_number;
            $sequence->increment('next_number');

            return $number;
        });
    }
}
