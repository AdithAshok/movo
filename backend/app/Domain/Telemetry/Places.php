<?php

namespace App\Domain\Telemetry;

use App\Domain\Telemetry\Models\Place;
use Illuminate\Support\Collection;

/** Named places and the grid MOVO groups positions into. Pure functions; callers load the places once. */
final class Places
{
    /**
     * The named place a point falls in (the nearest whose radius covers it), or null.
     *
     * @param  Collection<int, Place>  $places
     */
    public static function at(Collection $places, float $lat, float $lng): ?Place
    {
        $best = null;
        $bestMetres = INF;
        foreach ($places as $place) {
            $metres = self::metres($place->latitude, $place->longitude, $lat, $lng);
            if ($metres <= $place->radius_m && $metres < $bestMetres) {
                [$best, $bestMetres] = [$place, $metres];
            }
        }

        return $best;
    }

    /** Straight-line distance in metres (haversine). */
    public static function metres(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        [$a, $b, $dLat, $dLng] = [deg2rad($lat1), deg2rad($lat2), deg2rad($lat2 - $lat1), deg2rad($lng2 - $lng1)];

        return 6_371_000 * 2 * asin(min(1, sqrt(sin($dLat / 2) ** 2 + cos($a) * cos($b) * sin($dLng / 2) ** 2)));
    }

    /** Key of the grid square of about $metres that holds the point. */
    public static function cell(float $lat, float $lng, int $metres): string
    {
        $step = $metres / 111_320;   // metres in one degree of latitude

        return (int) floor($lat / $step).':'.(int) floor($lng / ($step / max(0.2, cos(deg2rad($lat)))));
    }
}
