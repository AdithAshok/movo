<?php

namespace App\Domain\Telemetry;

use App\Domain\Operations\Models\Duty;
use App\Domain\Telemetry\Models\VehiclePosition;
use App\Domain\Tenancy\CurrentOrganization;
use Carbon\CarbonImmutable;

/**
 * What a vehicle did over a period, worked out from its saved GPS fixes: the route, trips, stops,
 * over-speeding and time spent driving, idling and parked. Runs inside an organisation.
 *
 * Each fix's state holds until the next fix. A gap longer than gps.stale_minutes counts as Parked
 * when the ignition was off and the vehicle did not move, otherwise as No data.
 *
 * @phpstan-type Fix array{t: int, lat: float, lng: float, speed: int, ign: bool|null, km: float|null}
 * @phpstan-type Interval array{from: int, to: int, state: string, km: float, fix: Fix|null, next: Fix|null}
 * @phpstan-type DutySpan array{from: int, to: int, number: string}
 */
final class Track
{
    public const TIME_STATES = ['moving' => 'Driving', 'idle' => 'Engine on, standing', 'parked' => 'Parked', 'no_data' => 'No data'];

    /**
     * One day in the organisation's timezone.
     *
     * @return array<string, mixed>
     */
    public static function day(int $vehicleId, string $date): array
    {
        $from = CarbonImmutable::parse($date, self::timezone())->startOfDay();

        return self::between($vehicleId, $from, $from->addDay());
    }

    /**
     * @return array{points: list<array{0: float, 1: float}>, trips: list<array<string, mixed>>, stops: list<array<string, mixed>>,
     *     overspeeds: list<array<string, mixed>>, totals: array{km: float, km_no_duty: float, moving: int, idle: int, parked: int,
     *     no_data: int, max_speed: int, overspeeds: int, trips: int, speed_limit: int}}
     */
    public static function between(int $vehicleId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        [$start, $end] = [$from->getTimestamp(), min($to->getTimestamp(), now()->getTimestamp())];
        $fixes = $end > $start ? self::fixes($vehicleId, $from, $to) : [];
        $baseline = self::fixes($vehicleId, null, $from, 1)[0] ?? null;   // where it was when the period began
        $chain = $baseline ? [$baseline, ...$fixes] : $fixes;
        $duties = self::duties($vehicleId, $from, $to);

        // Intervals: [from, to) in seconds with the state of the fix that starts it and the distance to the next fix.
        $intervals = [];
        if ($baseline === null && $end > $start) {
            $intervals[] = ['from' => $start, 'to' => $fixes[0]['t'] ?? $end, 'state' => 'no_data', 'km' => 0.0, 'fix' => $fixes[0] ?? null, 'next' => $fixes[0] ?? null];
        }
        foreach ($chain as $i => $a) {
            $b = $chain[$i + 1] ?? null;
            $km = $b ? self::km($a, $b) : 0.0;
            [$s, $e] = [max($a['t'], $start), min($b['t'] ?? $end, $end)];
            if ($e > $s || $km > 0) {
                $intervals[] = ['from' => $s, 'to' => max($e, $s), 'state' => self::state($a, ($b['t'] ?? $end) - $a['t'], $km), 'km' => $km, 'fix' => $a, 'next' => $b ?? $a];
            }
        }

        $limit = self::speedLimit();
        $totals = ['km' => 0.0, 'km_no_duty' => 0.0, 'moving' => 0, 'idle' => 0, 'parked' => 0, 'no_data' => 0, 'max_speed' => 0, 'overspeeds' => 0, 'trips' => 0, 'speed_limit' => $limit];
        foreach ($intervals as $iv) {
            $totals[$iv['state']] += $iv['to'] - $iv['from'];
            $totals['km'] += $iv['km'];
            if (self::dutyAt($duties, intdiv($iv['from'] + $iv['to'], 2)) === null) {
                $totals['km_no_duty'] += $iv['km'];
            }
        }
        foreach ($fixes as $fix) {
            $totals['max_speed'] = max($totals['max_speed'], $fix['speed']);
        }

        [$trips, $stops] = self::tripsAndStops($intervals, $duties);
        $overspeeds = self::overspeeds($fixes, $limit, $end);

        return [
            'points' => array_map(fn ($f) => [$f['lat'], $f['lng']], $chain),
            // For playback: [unix time, lat, lng, km/h, ignition] per fix.
            'playback' => array_map(fn ($f) => [$f['t'], $f['lat'], $f['lng'], $f['speed'], $f['ign']], $chain),
            'trips' => $trips,
            'stops' => $stops,
            'overspeeds' => $overspeeds,
            'totals' => [...$totals, 'km' => round($totals['km'], 1), 'km_no_duty' => round($totals['km_no_duty'], 1),
                'moving' => intdiv($totals['moving'], 60), 'idle' => intdiv($totals['idle'], 60), 'parked' => intdiv($totals['parked'], 60),
                'no_data' => intdiv($totals['no_data'], 60), 'overspeeds' => count($overspeeds), 'trips' => count($trips)],
        ];
    }

    /**
     * Totals of several days of between() totals (max_speed is the highest).
     *
     * @param  array<array-key, array<string, int|float>>  $days  keyed by date or a plain list
     * @return array<string, int|float>
     */
    public static function sum(array $days): array
    {
        $total = ['km' => 0, 'km_no_duty' => 0, 'moving' => 0, 'idle' => 0, 'parked' => 0, 'no_data' => 0, 'max_speed' => 0, 'overspeeds' => 0, 'trips' => 0];
        foreach ($days as $day) {
            foreach ($total as $key => $value) {
                $total[$key] = $key === 'max_speed' ? max($value, $day[$key] ?? 0) : $value + ($day[$key] ?? 0);
            }
        }
        $total['km'] = round($total['km'], 1);
        $total['km_no_duty'] = round($total['km_no_duty'], 1);

        return $total;
    }

    /** "1 h 05 m" */
    public static function duration(int $minutes): string
    {
        return $minutes < 60 ? "{$minutes} m" : intdiv($minutes, 60).' h '.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT).' m';
    }

    public static function speedLimit(): int
    {
        return (int) (app(CurrentOrganization::class)->get()?->settings['gps_speed_limit_kmh'] ?? config('gps.speed_limit_kmh'));
    }

    public static function timezone(): string
    {
        return app(CurrentOrganization::class)->get()->timezone ?? config('app.timezone');
    }

    /** @return list<Fix> */
    private static function fixes(int $vehicleId, ?CarbonImmutable $from, CarbonImmutable $to, ?int $lastN = null): array
    {
        $query = VehiclePosition::where('vehicle_id', $vehicleId)->where('fixed_at', '<', $to->utc())
            ->when($from, fn ($q) => $q->where('fixed_at', '>=', $from->utc()))
            ->when($lastN, fn ($q) => $q->orderByDesc('fixed_at')->limit($lastN), fn ($q) => $q->orderBy('fixed_at'));

        // Plain rows, not models: a month of one fix a minute is ~45,000 rows.
        return $query->toBase()->get(['fixed_at', 'latitude', 'longitude', 'speed_kmh', 'ignition', 'device_km'])
            ->map(fn ($r) => ['t' => (int) strtotime($r->fixed_at.' UTC'), 'lat' => (float) $r->latitude, 'lng' => (float) $r->longitude,
                'speed' => (int) $r->speed_kmh, 'ign' => $r->ignition === null ? null : (bool) $r->ignition, 'km' => $r->device_km === null ? null : (float) $r->device_km])
            ->all();
    }

    /** @return list<DutySpan> */
    private static function duties(int $vehicleId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return Duty::where('vehicle_id', $vehicleId)->whereNotNull('actual_start_at')->where('actual_start_at', '<', $to)
            ->where(fn ($q) => $q->whereNull('actual_end_at')->orWhere('actual_end_at', '>', $from))
            ->get(['id', 'number', 'actual_start_at', 'actual_end_at'])
            ->map(fn (Duty $d) => ['from' => $d->actual_start_at->getTimestamp(), 'to' => $d->actual_end_at?->getTimestamp() ?? PHP_INT_MAX, 'number' => (string) $d->number])
            ->all();
    }

    /** @param  list<DutySpan>  $duties */
    private static function dutyAt(array $duties, int $t): ?string
    {
        foreach ($duties as $duty) {
            if ($t >= $duty['from'] && $t < $duty['to']) {
                return $duty['number'];
            }
        }

        return null;
    }

    /** @param  Fix  $fix */
    private static function state(array $fix, int $gapSeconds, float $km): string
    {
        if ($gapSeconds > (int) config('gps.stale_minutes') * 60) {
            return $fix['ign'] === false && $km < 0.2 ? 'parked' : 'no_data';
        }

        return match (true) {
            $fix['speed'] >= (int) config('gps.moving_kmh') => 'moving',
            $fix['ign'] === true => 'idle',
            default => 'parked',
        };
    }

    /**
     * The tracker's own counter when both fixes have it (a counter reset counts 0), else the straight line.
     *
     * @param  Fix  $a
     * @param  Fix  $b
     */
    private static function km(array $a, array $b): float
    {
        if ($a['km'] !== null && $b['km'] !== null) {
            return max(0.0, $b['km'] - $a['km']);
        }

        return Places::metres($a['lat'], $a['lng'], $b['lat'], $b['lng']) / 1000;
    }

    /**
     * Runs of driving become trips; a pause shorter than gps.stop_minutes (a signal, traffic) stays inside the trip.
     *
     * @param  list<Interval>  $intervals
     * @param  list<DutySpan>  $duties
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private static function tripsAndStops(array $intervals, array $duties): array
    {
        $groups = [];
        foreach ($intervals as $iv) {
            $moving = $iv['state'] === 'moving';
            if ($groups !== [] && $groups[array_key_last($groups)]['moving'] === $moving) {
                $groups[array_key_last($groups)]['items'][] = $iv;
            } else {
                $groups[] = ['moving' => $moving, 'items' => [$iv]];
            }
        }

        $merged = [];
        $stopSeconds = (int) config('gps.stop_minutes') * 60;
        foreach ($groups as $i => $group) {
            $last = array_key_last($merged);
            $short = ! $group['moving'] && isset($groups[$i + 1]) && end($group['items'])['to'] - $group['items'][0]['from'] < $stopSeconds
                && ! in_array('no_data', array_column($group['items'], 'state'), true);
            if ($last !== null && $merged[$last]['moving'] && ($group['moving'] || $short)) {
                array_push($merged[$last]['items'], ...$group['items']);
            } else {
                $merged[] = $group;
            }
        }

        $tz = self::timezone();
        $at = fn (int $t) => CarbonImmutable::createFromTimestamp($t, $tz);
        $trips = $stops = [];
        foreach ($merged as $group) {
            $items = $group['items'];
            [$first, $last] = [$items[0], end($items)];
            $row = ['from' => $at($first['from']), 'to' => $at($last['to']), 'minutes' => intdiv($last['to'] - $first['from'], 60)];
            if ($group['moving']) {
                $speeds = array_map(fn ($iv) => $iv['fix']['speed'], $items);
                $trips[] = [...$row, 'km' => round(array_sum(array_column($items, 'km')), 1), 'max_speed' => max($speeds),
                    'start' => $first['fix'], 'end' => $last['next'], 'duty' => self::dutyAt($duties, intdiv($first['from'] + $last['to'], 2))];
            } elseif ($first['fix'] !== null) {
                $idle = array_sum(array_map(fn ($iv) => $iv['state'] === 'idle' ? $iv['to'] - $iv['from'] : 0, $items));
                $stops[] = [...$row, 'place' => $first['fix'], 'idle_minutes' => intdiv($idle, 60),
                    'no_data' => in_array('no_data', array_column($items, 'state'), true)];
            }
        }

        return [$trips, $stops];
    }

    /**
     * Each run of fixes above the limit is one event, lasting until the next fix under it.
     *
     * @param  list<Fix>  $fixes
     * @return list<array<string, mixed>>
     */
    private static function overspeeds(array $fixes, int $limit, int $end): array
    {
        $tz = self::timezone();
        $events = [];
        $run = null;
        foreach ([...$fixes, null] as $fix) {
            if ($fix !== null && $fix['speed'] > $limit) {
                $run ??= ['from' => $fix['t'], 'top' => $fix];
                if ($fix['speed'] > $run['top']['speed']) {
                    $run['top'] = $fix;
                }
            } elseif ($run !== null) {
                $events[] = ['from' => CarbonImmutable::createFromTimestamp($run['from'], $tz),
                    'minutes' => max(1, intdiv(($fix['t'] ?? $end) - $run['from'], 60)), 'speed' => $run['top']['speed'], 'place' => $run['top']];
                $run = null;
            }
        }

        return $events;
    }

    /**
     * Google Maps link for a fix.
     *
     * @param  array{lat: float, lng: float}  $fix
     */
    public static function mapUrl(array $fix): string
    {
        return "https://www.google.com/maps/search/?api=1&query={$fix['lat']},{$fix['lng']}";
    }
}
