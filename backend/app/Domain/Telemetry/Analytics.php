<?php

namespace App\Domain\Telemetry;

use App\Domain\Expenses\Enums\ExpenseCategory;
use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Operations\Models\Duty;
use App\Domain\Telemetry\Models\Place;
use App\Domain\Tenancy\CurrentOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * What a vehicle's GPS fixes, fuel entries and duties say over a period: the places it goes, when it
 * drives, how much it is used, idling cost, km per litre and how each driver drives. Runs inside an
 * organisation. shortcut: worked out on each visit and cached 10 minutes; save daily summaries if it gets slow.
 */
final class Analytics
{
    public const BREAK_MINUTES = 15;        // a stop this long counts as a rest break

    public const PLACE_STOP_MINUTES = 10;   // shorter stops are not "visits"

    public const NIGHT = [22, 5];           // night driving: 22:00 to 05:00

    /**
     * Dates are days in the organisation's timezone, both included.
     *
     * @return array<string, mixed>
     */
    public static function period(Vehicle $vehicle, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $organizationId = app(CurrentOrganization::class)->require();
        $key = "gps:analytics:{$organizationId}:{$vehicle->id}:{$from->toDateString()}:{$to->toDateString()}:".Place::count().':'.Place::max('updated_at');   // naming a place refreshes it

        // The result holds models and dates, which the shared cache refuses to unserialize (cache.serializable_classes = false),
        // so it is kept for this request only; Insights caches its plain findings across requests.
        // shortcut: recomputed on each page load (well under a second a vehicle); save daily summaries when that gets slow.
        return Cache::store('array')->remember($key, 600, fn () => self::compute($vehicle, $from, $to));
    }

    /** @return array<string, mixed> */
    private static function compute(Vehicle $vehicle, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $places = Place::all();
        $days = $trips = $stops = $cells = [];
        // Day by day keeps memory flat over long periods; trips and stops cut at midnight are joined again.
        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            $track = Track::day($vehicle->id, $day->toDateString());
            $days[$day->toDateString()] = $track['totals'];
            $trips = self::append($trips, $track['trips']);
            $stops = self::append($stops, $track['stops']);
            foreach ($track['points'] as [$lat, $lng]) {
                $cell = Places::cell($lat, $lng, 500);
                $cells[$cell] ??= ['lat' => $lat, 'lng' => $lng, 'count' => 0];
                $cells[$cell]['count']++;
            }
        }
        $totals = ['trips' => count($trips)] + Track::sum($days);   // a trip across midnight is one trip, not one a day
        $used = array_filter($days, fn ($t) => $t['km'] >= 1);
        $idleLitres = $totals['idle'] / 60 * (float) config('gps.idle_litres_per_hour');
        $pricePerLitre = self::fuelPrice($to);

        return [
            'totals' => $totals,
            'days' => $days,
            'use' => [
                'days' => count($days), 'used' => count($used), 'idle_days' => count($days) - count($used),
                'driving_per_day' => $used ? intdiv($totals['moving'], count($used)) : 0,
            ],
            'idling' => ['minutes' => $totals['idle'], 'litres' => round($idleLitres, 1), 'price_minor' => $pricePerLitre,
                'cost_minor' => $pricePerLitre === null ? null : (int) round($idleLitres * $pricePerLitre)],
            'places' => self::places($stops, $places),
            'density' => array_values($cells),
            'patterns' => self::patterns($trips, $days, $places),
            'no_duty_trips' => array_values(array_map(fn ($t) => array_intersect_key($t, array_flip(['from', 'to', 'minutes', 'km'])),
                array_filter($trips, fn ($t) => $t['duty'] === null && $t['km'] >= 1))),
            'fuel' => self::fuel($vehicle, $from, $to, $totals['km']),
            'drivers' => self::drivers($vehicle, $from, $to),
        ];
    }

    /**
     * Adds a day's trips or stops to the list. Track::day ends the last one at midnight and starts the next day's
     * first one there, so one that ran across midnight is joined back up (else every night parked is two visits).
     *
     * @param  list<array<string, mixed>>  $list
     * @param  list<array<string, mixed>>  $day
     * @return list<array<string, mixed>>
     */
    public static function append(array $list, array $day): array
    {
        $last = array_key_last($list);
        if ($last !== null && $day !== [] && $list[$last]['to']->eq($day[0]['from'])) {
            [$a, $b] = [$list[$last], array_shift($day)];
            $list[$last] = [...$a, 'to' => $b['to'], 'minutes' => intdiv($b['to']->getTimestamp() - $a['from']->getTimestamp(), 60),
                ...array_intersect_key($b, ['end' => 0]),
                ...(isset($a['km']) ? ['km' => round($a['km'] + $b['km'], 1), 'max_speed' => max($a['max_speed'], $b['max_speed'])] : []),
                ...(isset($a['idle_minutes']) ? ['idle_minutes' => $a['idle_minutes'] + $b['idle_minutes'], 'no_data' => $a['no_data'] || $b['no_data']] : [])];
        }

        return [...$list, ...$day];
    }

    /**
     * Stops of PLACE_STOP_MINUTES or more, grouped by named place or by a ~300 m square.
     *
     * @param  list<array<string, mixed>>  $stops
     * @param  Collection<int, Place>  $places
     * @return array{top: list<array<string, mixed>>, base: array<string, mixed>|null}
     */
    private static function places(array $stops, Collection $places): array
    {
        $groups = [];
        $nights = [];
        foreach ($stops as $stop) {
            if ($stop['minutes'] < self::PLACE_STOP_MINUTES) {
                continue;
            }
            [$lat, $lng] = [$stop['place']['lat'], $stop['place']['lng']];
            $named = Places::at($places, $lat, $lng);
            $key = $named ? "place:{$named->id}" : Places::cell($lat, $lng, 300);
            $groups[$key] ??= ['key' => $key, 'place' => $named, 'lat' => $named->latitude ?? $lat, 'lng' => $named->longitude ?? $lng,
                'visits' => 0, 'minutes' => 0, 'last' => $stop['to']];
            $groups[$key]['visits']++;
            $groups[$key]['minutes'] += $stop['minutes'];
            $groups[$key]['last'] = $stop['to']->max($groups[$key]['last']);
            // Parked over 02:00: where the vehicle spends the night.
            $twoAm = $stop['from']->hour < 2 ? $stop['from']->setTime(2, 0) : $stop['from']->addDay()->setTime(2, 0);
            if ($stop['to']->gte($twoAm)) {
                $nights[$key] = ($nights[$key] ?? 0) + 1;
            }
        }
        foreach ($nights as $key => $count) {
            $groups[$key]['nights'] = $count;
        }
        usort($groups, fn ($a, $b) => [$b['visits'], $b['minutes']] <=> [$a['visits'], $a['minutes']]);
        arsort($nights);
        $baseKey = array_key_first($nights);
        $base = $baseKey === null ? null : collect($groups)->firstWhere('key', $baseKey);

        return ['top' => array_slice($groups, 0, 12), 'base' => $base && ! ($base['place']->is_base ?? false) ? $base : null];
    }

    /**
     * @param  list<array<string, mixed>>  $trips
     * @param  array<string, array<string, int|float>>  $days
     * @param  Collection<int, Place>  $places
     * @return array<string, mixed>
     */
    private static function patterns(array $trips, array $days, Collection $places): array
    {
        $grid = array_fill(1, 7, array_fill(0, 24, 0));   // ISO weekday × hour of trip start
        $weeks = $journeys = [];
        foreach ($trips as $trip) {
            $grid[$trip['from']->dayOfWeekIso][$trip['from']->hour]++;
            $week = $trip['from']->startOfWeek()->toDateString();
            $weeks[$week] ??= ['trips' => 0, 'km' => 0.0];
            $weeks[$week]['trips']++;
            $weeks[$week]['km'] += $trip['km'];
            $a = Places::at($places, $trip['start']['lat'], $trip['start']['lng']);
            $b = Places::at($places, $trip['end']['lat'], $trip['end']['lng']);
            if ($a && $b && $a->id !== $b->id) {
                $journeys["{$a->name} → {$b->name}"][] = $trip['minutes'];
            }
        }
        $journeys = collect($journeys)->map(fn ($minutes, $name) => ['name' => $name, 'count' => count($minutes), 'usual_minutes' => (int) self::median($minutes)])
            ->sortByDesc('count')->take(10)->values()->all();
        $busiest = collect($days)->sortByDesc('km')->keys()->first();

        return [
            'grid' => $grid,
            'weeks' => array_map(fn ($w) => [...$w, 'km' => round($w['km'], 1)], $weeks),
            'journeys' => $journeys,
            'average_km' => $trips ? round(array_sum(array_column($trips, 'km')) / count($trips), 1) : 0,
            'average_minutes' => $trips ? intdiv(array_sum(array_column($trips, 'minutes')), count($trips)) : 0,
            'longest' => collect($trips)->sortByDesc('km')->first(),
            'busiest_day' => $busiest !== null && $days[$busiest]['km'] > 0 ? ['date' => $busiest, ...$days[$busiest]] : null,
        ];
    }

    /**
     * Fills in the period with km per litre between full-tank fills (GPS km) and what looks wrong.
     *
     * @return array<string, mixed>
     */
    private static function fuel(Vehicle $vehicle, CarbonImmutable $from, CarbonImmutable $to, float $periodKm): array
    {
        // 90 days before the period too: the median that low km per litre is compared with.
        $expenses = Expense::where('vehicle_id', $vehicle->id)->where('category', ExpenseCategory::Fuel)
            ->where('status', '!=', ExpenseStatus::Rejected)->where('litres', '>', 0)
            ->whereBetween('spent_on', [$from->subDays(90)->toDateString(), $to->toDateString()])
            ->orderBy('spent_on')->orderBy('id')->get();

        $fills = [];
        $lastFull = null;      // previous full-tank fill with a GPS reading
        $since = 0.0;          // litres bought after it
        $spent = 0;            // and what they cost
        $previous = null;
        foreach ($expenses as $expense) {
            $litres = (float) $expense->litres;
            $fill = ['expense' => $expense, 'litres' => $litres, 'kmpl' => null, 'km' => null, 'per_km_minor' => null, 'flags' => []];
            $since += $litres;
            $spent += $expense->amount_minor;
            if ($expense->full_tank && $expense->gps_km !== null) {
                if ($lastFull !== null && $expense->gps_km > $lastFull->gps_km) {
                    $fill['km'] = round($expense->gps_km - $lastFull->gps_km, 1);
                    $fill['kmpl'] = round($fill['km'] / $since, 2);
                    $fill['per_km_minor'] = (int) round($spent / $fill['km']);
                }
                [$lastFull, $since, $spent] = [$expense, 0.0, 0];
            }
            $fill['after_full'] = $previous?->full_tank && $previous->gps_km !== null && $expense->gps_km !== null
                ? max(0.0, $expense->gps_km - $previous->gps_km) : null;
            if ($vehicle->tank_litres && $litres > $vehicle->tank_litres) {
                $fill['flags'][] = "More than the tank holds ({$vehicle->tank_litres} L)";
            }
            $fills[] = $fill;
            $previous = $expense;
        }

        $median = self::median(array_values(array_filter(array_column($fills, 'kmpl'))));
        foreach ($fills as &$fill) {
            if ($median === null) {
                break;
            }
            if ($fill['kmpl'] !== null && $fill['kmpl'] < $median * 0.85) {
                $fill['flags'][] = 'Km per litre more than 15% below usual ('.round($median, 1).')';
            } elseif ($fill['after_full'] !== null && $fill['litres'] > $fill['after_full'] / $median * 1.3 + 3) {
                // The tank was full at the last fill, so it cannot take more than the km since then used.
                $fill['flags'][] = 'More litres than '.round($fill['after_full']).' km since the last full tank needs';
            }
        }
        unset($fill);

        $inPeriod = array_values(array_filter($fills, fn ($f) => $f['expense']->spent_on->gte($from->startOfDay())));
        $amount = array_sum(array_map(fn ($f) => $f['expense']->amount_minor, $inPeriod));

        return [
            'fills' => $inPeriod,
            'litres' => round(array_sum(array_column($inPeriod, 'litres')), 1),
            'amount_minor' => $amount,
            'per_km_minor' => $periodKm >= 1 ? (int) round($amount / $periodKm) : null,
            'median_kmpl' => $median === null ? null : round($median, 1),
            'flagged' => count(array_filter($inPeriod, fn ($f) => $f['flags'] !== [])),
        ];
    }

    /** The vehicle's usual km per litre over the last 90 days, or null without two full-tank fills. */
    public static function kmPerLitre(Vehicle $vehicle): ?float
    {
        $today = app(CurrentOrganization::class)->today();

        return self::fuel($vehicle, $today, $today, 0)['median_kmpl'];
    }

    /**
     * Driving behaviour per driver, from the duties that started in the period.
     *
     * @return list<array<string, mixed>>
     */
    private static function drivers(Vehicle $vehicle, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $duties = Duty::with('driver')->where('vehicle_id', $vehicle->id)->whereNotNull('actual_start_at')
            ->whereBetween('actual_start_at', [$from->startOfDay()->utc(), $to->endOfDay()->utc()])->get();

        $rows = [];
        foreach ($duties as $duty) {
            $track = Track::between($vehicle->id, CarbonImmutable::parse($duty->actual_start_at), CarbonImmutable::parse($duty->actual_end_at ?? now()));
            $row = $rows[$duty->driver_id] ?? ['driver' => $duty->driver, 'duties' => 0, 'km' => 0.0, 'driving' => 0, 'idle' => 0, 'overspeed' => 0, 'night' => 0, 'longest' => 0];
            $row['duties']++;
            $row['km'] += $track['totals']['km'];
            $row['driving'] += $track['totals']['moving'];
            $row['idle'] += $track['totals']['idle'];
            $row['overspeed'] += array_sum(array_column($track['overspeeds'], 'minutes'));
            $row['night'] += array_sum(array_map(fn ($t) => self::nightMinutes($t['from'], $t['to']), $track['trips']));
            $row['longest'] = max($row['longest'], self::longestStretch($track['trips']));
            $rows[$duty->driver_id] = $row;
        }

        return array_values(array_map(fn ($r) => [...$r, 'km' => round($r['km'], 1), ...self::score($r['driving'], $r['idle'], $r['overspeed'], $r['night'], $r['longest'])], $rows));
    }

    /**
     * 0–100, and what each factor took off. Shares of driving time, so long duties are not punished.
     *
     * @return array{score: int, factors: array<string, int>}
     */
    public static function score(int $driving, int $idle, int $overspeed, int $night, int $longest): array
    {
        $share = fn (int $part, int $whole) => $whole > 0 ? $part * 100 / $whole : 0;
        $factors = [
            'Over-speeding' => (int) min(40, round($share($overspeed, $driving) * 2)),
            'Engine on, standing' => (int) min(20, round($share($idle, $driving + $idle) * 0.5)),
            'Night driving' => (int) min(15, round($share($night, $driving) * 0.3)),
            'Long stretches without a break' => $longest > 150 ? min(25, intdiv($longest - 150, 6)) : 0,
        ];

        return ['score' => max(0, 100 - array_sum($factors)), 'factors' => $factors];
    }

    /**
     * Runs of trips with no stop of BREAK_MINUTES between them: from, to and minutes of each.
     *
     * @param  list<array<string, mixed>>  $trips  in time order
     * @return list<array{from: CarbonImmutable, to: CarbonImmutable, minutes: int}>
     */
    public static function stretches(array $trips): array
    {
        $runs = [];
        foreach ($trips as $trip) {
            $last = array_key_last($runs);
            if ($last !== null && $trip['from']->getTimestamp() - $runs[$last]['to']->getTimestamp() < self::BREAK_MINUTES * 60) {
                $runs[$last]['to'] = $trip['to'];
                $runs[$last]['minutes'] = intdiv($trip['to']->getTimestamp() - $runs[$last]['from']->getTimestamp(), 60);
            } else {
                $runs[] = ['from' => $trip['from'], 'to' => $trip['to'], 'minutes' => intdiv($trip['to']->getTimestamp() - $trip['from']->getTimestamp(), 60)];
            }
        }

        return $runs;
    }

    /** @param  list<array<string, mixed>>  $trips  in time order */
    public static function longestStretch(array $trips): int
    {
        return max([0, ...array_column(self::stretches($trips), 'minutes')]);
    }

    /** Minutes of [from, to) inside 22:00–05:00 local. */
    public static function nightMinutes(CarbonImmutable $from, CarbonImmutable $to): int
    {
        $minutes = 0;
        for ($day = $from->startOfDay()->subDay(); $day->lt($to); $day = $day->addDay()) {
            $overlap = min($to->getTimestamp(), $day->addDay()->setTime(self::NIGHT[1], 0)->getTimestamp())
                - max($from->getTimestamp(), $day->setTime(self::NIGHT[0], 0)->getTimestamp());
            $minutes += max(0, intdiv($overlap, 60));
        }

        return $minutes;
    }

    /** Paise per litre at the latest fuel fill on or before $to (any vehicle), or null. */
    public static function fuelPrice(CarbonImmutable $to): ?int
    {
        $fill = Expense::where('category', ExpenseCategory::Fuel)->where('status', '!=', ExpenseStatus::Rejected)->where('litres', '>', 0)
            ->where('spent_on', '<=', $to->toDateString())->orderByDesc('spent_on')->orderByDesc('id')->first();

        return $fill ? (int) round($fill->amount_minor / (float) $fill->litres) : null;
    }

    /** @param  list<int|float>  $values */
    private static function median(array $values): ?float
    {
        if ($values === []) {
            return null;
        }
        sort($values);
        $mid = intdiv(count($values), 2);

        return count($values) % 2 ? (float) $values[$mid] : ($values[$mid - 1] + $values[$mid]) / 2;
    }
}
