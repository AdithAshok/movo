<?php

namespace App\Domain\Parties;

use App\Domain\Bookings\Models\Booking;
use App\Domain\Parties\Models\Partner;
use App\Domain\Telemetry\Places;
use Illuminate\Support\Collection;

/** Finding our hotels and restaurants for a trip: by the place names on it, or near the planned road. */
final class Partners
{
    /** How far off the road a partner still counts as "on the way". */
    public const NEAR_KM = 5;

    /**
     * Partners whose town or area appears in one of the trip's places ("Munnar" in "Munnar, Kerala, India").
     *
     * @param  list<string|null>  $places
     * @return Collection<int, Partner>
     */
    public static function inPlaces(array $places): Collection
    {
        $places = array_values(array_filter(array_map(fn ($p) => mb_strtolower(trim((string) $p)), $places)));
        if ($places === []) {
            return collect();
        }

        return self::active()->filter(function (Partner $partner) use ($places) {
            $town = mb_strtolower(trim((string) $partner->place));
            if (mb_strlen($town) < 3) {
                return false;
            }

            return collect($places)->contains(fn (string $place) => str_contains($place, $town) || str_contains($town, $place));
        })->values();
    }

    /** @return Collection<int, Partner> */
    public static function forBooking(Booking $booking): Collection
    {
        return self::inPlaces([$booking->pickup_location, ...$booking->stops->pluck('place')->all(), $booking->drop_location]);
    }

    /**
     * Partners within NEAR_KM of a planned road, in the order the road reaches them, with how far along (km_along).
     *
     * @param  list<array{0: float, 1: float}>  $points  the route, start to end
     * @return Collection<int, Partner>
     */
    public static function nearRoute(array $points, float $km = self::NEAR_KM): Collection
    {
        if ($points === []) {
            return collect();
        }
        // shortcut: every 5th point is enough for a road (Google points are ~100 m apart); use the full line if partners go missing.
        $sample = array_values(array_filter($points, fn ($i) => $i % 5 === 0 || $i === count($points) - 1, ARRAY_FILTER_USE_KEY));
        $along = [0.0];
        for ($i = 1; $i < count($sample); $i++) {
            $along[$i] = $along[$i - 1] + Places::metres($sample[$i - 1][0], $sample[$i - 1][1], $sample[$i][0], $sample[$i][1]) / 1000;
        }

        return self::active()->whereNotNull('latitude')->map(function (Partner $partner) use ($sample, $along) {
            $best = [PHP_FLOAT_MAX, 0];
            foreach ($sample as $i => [$lat, $lng]) {
                $metres = Places::metres($partner->latitude, $partner->longitude, $lat, $lng);
                if ($metres < $best[0]) {
                    $best = [$metres, $i];
                }
            }
            $partner->setAttribute('km_off', round($best[0] / 1000, 1));
            $partner->setAttribute('km_along', round($along[$best[1]]));

            return $partner;
        })->filter(fn (Partner $p) => $p->getAttribute('km_off') <= $km)->sortBy('km_along')->values();
    }

    /** @return Collection<int, Partner> tie-ups first */
    private static function active(): Collection
    {
        return Partner::with('category')->whereNull('archived_at')->orderByDesc('has_tie_up')->orderBy('name')->get();
    }
}
