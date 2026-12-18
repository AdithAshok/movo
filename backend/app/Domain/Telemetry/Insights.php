<?php

namespace App\Domain\Telemetry;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Maintenance\Maintenance;
use App\Domain\Operations\Enums\DutyStatus;
use App\Domain\Operations\Models\Duty;
use App\Domain\Telemetry\Models\VehiclePosition;
use App\Domain\Tenancy\CurrentOrganization;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Findings worked out by fixed rules from the last four weeks of GPS analytics, duties, fuel and service
 * schedules. Each has a severity, the figures behind it and a link to where it came from. The AI writer
 * (P5) will read these same findings. Runs inside an organisation; cached 10 minutes.
 *
 * @phpstan-type Finding array{rule: string, severity: string, vehicle: string, title: string, detail: string, link: string|null, items: list<string>}
 */
final class Insights
{
    public const SEVERITIES = ['danger' => ['Act now', 'danger', 'circle-alert'], 'warning' => ['Look at this', 'warning', 'triangle-alert'], 'info' => ['Good to know', 'info', 'info']];

    public const DAYS = 28;

    public const LONG_STRETCH_MINUTES = 150;   // 2½ hours of driving without a break

    /** @return list<Finding> most serious first */
    public static function all(): array
    {
        $organizationId = app(CurrentOrganization::class)->require();

        return Cache::remember("gps:insights:{$organizationId}", 600, function () {
            $today = app(CurrentOrganization::class)->today();
            $vehicles = Vehicle::whereHas('gpsTracker')->whereNull('archived_at')->orderBy('registration_no')->get();
            $latest = Gps::latest($vehicles->modelKeys());
            $findings = [];
            foreach ($vehicles as $vehicle) {
                $a = Analytics::period($vehicle, $today->subDays(self::DAYS - 1), $today);
                array_push($findings, ...self::forVehicle($vehicle, $a, $latest->get($vehicle->id), $today));
            }
            $order = array_flip(array_keys(self::SEVERITIES));
            usort($findings, fn ($x, $y) => $order[$x['severity']] <=> $order[$y['severity']]);

            return $findings;
        });
    }

    /**
     * Fleet totals of the last 7 days, for the dashboard (from the same cached analytics).
     *
     * @return array<string, int|float>
     */
    public static function week(): array
    {
        $today = app(CurrentOrganization::class)->today();
        $days = [];
        foreach (Vehicle::whereHas('gpsTracker')->whereNull('archived_at')->get() as $vehicle) {
            array_push($days, ...self::lastDays(Analytics::period($vehicle, $today->subDays(self::DAYS - 1), $today), $today, 0, 7));
        }

        return Track::sum($days);
    }

    /**
     * @param  array<string, mixed>  $a  Analytics::period() of the last DAYS days, ending today
     * @return list<Finding>
     */
    public static function forVehicle(Vehicle $vehicle, array $a, ?VehiclePosition $latest, CarbonImmutable $today): array
    {
        return array_values(array_filter([
            self::trackerSilent($vehicle, $latest),
            self::kmWithNoDuty($vehicle, $a, $today),
            self::idling($vehicle, $a, $today),
            self::kmPerLitreFalling($vehicle, $a),
            self::fuelMismatch($vehicle, $a),
            self::overspeedUp($vehicle, $a, $today),
            ...self::longStretches($vehicle, $a),
            self::kmMismatches($vehicle, $today),
            ...self::serviceSoon($vehicle, $a, $today),
            self::unused($vehicle, $a),
            self::nightDriving($vehicle, $a),
        ]));
    }

    /**
     * Rule 6: a duty is running but the tracker has stopped sending.
     *
     * @return Finding|null
     */
    public static function trackerSilent(Vehicle $vehicle, ?VehiclePosition $latest): ?array
    {
        $duty = Duty::where('vehicle_id', $vehicle->id)->where('status', DutyStatus::InProgress)->first();
        if ($duty === null || ! in_array(Gps::state($latest), ['stale', 'none'], true)) {
            return null;
        }

        return self::finding('tracker_silent', 'danger', $vehicle, "Tracker silent during duty {$duty->number}",
            $latest ? 'Last position '.$latest->fixed_at->diffForHumans().'. Call the driver, and check the tracker is powered.' : 'No position from this tracker yet.',
            route('duties.show', $duty));
    }

    /**
     * Rule 1: km driven this week with no duty running, with those trips.
     *
     * @param  array<string, mixed>  $a
     * @return Finding|null
     */
    public static function kmWithNoDuty(Vehicle $vehicle, array $a, CarbonImmutable $today): ?array
    {
        $km = array_sum(array_column(self::lastDays($a, $today, 0, 7), 'km_no_duty'));
        if ($km < (float) config('gps.insights.no_duty_km')) {
            return null;
        }
        $trips = array_filter($a['no_duty_trips'], fn ($t) => $t['from']->gte($today->subDays(6)));
        usort($trips, fn ($x, $y) => $y['from'] <=> $x['from']);

        return self::finding('no_duty_km', 'warning', $vehicle, number_format($km, 1).' km driven with no duty this week',
            'Trips with no duty running: personal use, or a duty that was not entered.',
            route('gps.history', [$vehicle, 'date' => ($trips[0]['from'] ?? $today)->toDateString()]),
            array_map(fn ($t) => $t['from']->format('D d M, g:i a').' · '.number_format($t['km'], 1).' km · '.Track::duration($t['minutes']), array_slice($trips, 0, 5)));
    }

    /**
     * Rule 2: engine on while standing this week, and what it cost.
     *
     * @param  array<string, mixed>  $a
     * @return Finding|null
     */
    public static function idling(Vehicle $vehicle, array $a, CarbonImmutable $today): ?array
    {
        $minutes = array_sum(array_column(self::lastDays($a, $today, 0, 7), 'idle'));
        if ($minutes < (int) config('gps.insights.idle_minutes')) {
            return null;
        }
        $litres = $minutes / 60 * (float) config('gps.idle_litres_per_hour');
        $price = $a['idling']['price_minor'];

        return self::finding('idling', 'warning', $vehicle, 'Engine on, standing for '.Track::duration($minutes).' this week',
            'About '.round($litres, 1).' L of fuel'.($price ? ', '.Money::format((int) round($litres * $price)) : '').' (estimate). Ask drivers to switch off when waiting.',
            route('gps.analytics', ['vehicle' => $vehicle->id]));
    }

    /**
     * Rule 3: the last full tank gave clearly fewer km per litre than usual.
     *
     * @param  array<string, mixed>  $a
     * @return Finding|null
     */
    public static function kmPerLitreFalling(Vehicle $vehicle, array $a): ?array
    {
        $measured = array_filter($a['fuel']['fills'], fn ($f) => $f['kmpl'] !== null);
        $last = $measured === [] ? null : end($measured);
        if ($last === null || $a['fuel']['median_kmpl'] === null || $last['kmpl'] >= $a['fuel']['median_kmpl'] * 0.85) {
            return null;
        }

        return self::finding('kmpl_falling', 'warning', $vehicle, "Km per litre down to {$last['kmpl']}",
            "The last full tank ({$last['expense']->spent_on->format('d M')}) gave {$last['kmpl']} km a litre against a usual {$a['fuel']['median_kmpl']}. Check tyres, filters and driving, or the fuel bill.",
            route('expenses.show', $last['expense']));
    }

    /**
     * Rule 11: fills larger than the tank, or than the km since the last full tank need.
     *
     * @param  array<string, mixed>  $a
     * @return Finding|null
     */
    public static function fuelMismatch(Vehicle $vehicle, array $a): ?array
    {
        $odd = array_filter($a['fuel']['fills'], fn ($f) => array_filter($f['flags'], fn ($flag) => ! str_starts_with($flag, 'Km per litre')) !== []);
        if ($odd === []) {
            return null;
        }

        return self::finding('fuel_mismatch', 'warning', $vehicle, count($odd).' fuel '.(count($odd) === 1 ? 'fill does' : 'fills do').' not match the km driven',
            'Check the bills against the pump receipts.', route('gps.analytics', ['vehicle' => $vehicle->id]),
            array_values(array_map(fn ($f) => $f['expense']->spent_on->format('d M').' · '.$f['litres'].' L · '.implode('; ', $f['flags']), $odd)));
    }

    /**
     * Rule 4: more over-speeding this week than the week before.
     *
     * @param  array<string, mixed>  $a
     * @return Finding|null
     */
    public static function overspeedUp(Vehicle $vehicle, array $a, CarbonImmutable $today): ?array
    {
        [$now, $before] = [array_sum(array_column(self::lastDays($a, $today, 0, 7), 'overspeeds')), array_sum(array_column(self::lastDays($a, $today, 7, 7), 'overspeeds'))];
        if ($now < 3 || $now <= $before) {
            return null;
        }

        return self::finding('overspeed_up', 'warning', $vehicle, "Over the speed limit {$now} times this week",
            "Up from {$before} the week before (limit ".Track::speedLimit().' km/h).', route('gps.report', ['vehicle' => $vehicle->id]));
    }

    /**
     * Rule 5: a driver drove more than 2½ hours without a break.
     *
     * @param  array<string, mixed>  $a
     * @return list<Finding>
     */
    public static function longStretches(Vehicle $vehicle, array $a): array
    {
        return array_values(array_map(fn ($d) => self::finding('long_stretch', 'warning', $vehicle,
            "{$d['driver']->name} drove ".Track::duration($d['longest']).' without a break',
            'In the last four weeks, with no stop of '.Analytics::BREAK_MINUTES.' minutes. Plan breaks every two hours on long trips.',
            route('gps.analytics', ['vehicle' => $vehicle->id])), array_filter($a['drivers'], fn ($d) => $d['longest'] > self::LONG_STRETCH_MINUTES)));
    }

    /**
     * Rule 7: GPS km and odometer km differ on two or more recent duties.
     *
     * @return Finding|null
     */
    public static function kmMismatches(Vehicle $vehicle, CarbonImmutable $today): ?array
    {
        $duties = Duty::with(['startReading', 'endReading'])->where('vehicle_id', $vehicle->id)->where('status', DutyStatus::Completed)
            ->where('actual_end_at', '>=', $today->subDays(self::DAYS - 1)->utc())->orderByDesc('actual_end_at')->get();
        $odd = $duties->filter(fn (Duty $d) => Gps::kmMismatch(Gps::dutyKm($d), $d->kilometres()));
        if ($odd->count() < 2) {
            return null;
        }

        return self::finding('km_mismatch', 'warning', $vehicle, "GPS and odometer km differ on {$odd->count()} of {$duties->count()} duties",
            'By more than '.config('gps.km_mismatch_percent').'%. Check the odometer photos: a wrong reading changes the bill.',
            route('duties.show', $odd->first()), $odd->map(fn (Duty $d) => "{$d->number} · GPS ".Gps::dutyKm($d)." km, odometer {$d->kilometres()} km")->values()->all());
    }

    /**
     * Rule 8: a service falls due within two weeks at the vehicle's current km a day.
     *
     * @param  array<string, mixed>  $a
     * @return list<Finding>
     */
    public static function serviceSoon(Vehicle $vehicle, array $a, CarbonImmutable $today): array
    {
        $perDay = $a['totals']['km'] / self::DAYS;
        if ($perDay < 1) {
            return [];
        }
        $findings = [];
        foreach (Maintenance::dueList($today, $vehicle->id) as $row) {
            ['due_km' => $dueKm, 'state' => $state] = $row['status'];
            if ($state !== 'ok' || $dueKm === null || $row['current_km'] === null) {
                continue;   // overdue and due-soon items are already on Maintenance
            }
            $days = (int) ceil(($dueKm - $row['current_km']) / $perDay);
            if ($days <= 14) {
                $findings[] = self::finding('service_soon', 'info', $vehicle, "{$row['schedule']->label} due in about {$days} days",
                    'At its current use of '.round($perDay).' km a day it reaches '.number_format($dueKm).' km around '.$today->addDays($days)->format('d M').'. Book the garage.',
                    route('maintenance.index'));
            }
        }

        return $findings;
    }

    /**
     * Rule 9: not driven for three days or more, up to today (days with no tracker data do not count).
     *
     * @param  array<string, mixed>  $a
     * @return Finding|null
     */
    public static function unused(Vehicle $vehicle, array $a): ?array
    {
        $run = 0;
        foreach (array_reverse($a['days']) as $totals) {
            if ($totals['km'] >= 1 || $totals['no_data'] > 720) {
                break;
            }
            $run++;
        }
        if ($run < 3) {
            return null;
        }

        return self::finding('unused', 'info', $vehicle, "Not used for {$run} days", 'Idle vehicles still cost insurance, tax and EMI. Offer it for bookings.',
            route('gps.analytics', ['vehicle' => $vehicle->id]));
    }

    /**
     * Rule 10: a large share of duty driving at night (22:00–05:00).
     *
     * @param  array<string, mixed>  $a
     * @return Finding|null
     */
    public static function nightDriving(Vehicle $vehicle, array $a): ?array
    {
        [$night, $driving] = [array_sum(array_column($a['drivers'], 'night')), array_sum(array_column($a['drivers'], 'driving'))];
        if ($night < 60 || $night * 100 < $driving * (int) config('gps.insights.night_percent')) {
            return null;
        }

        return self::finding('night_driving', 'info', $vehicle, round($night * 100 / $driving).'% of duty driving at night',
            Track::duration($night).' between 22:00 and 05:00 in the last four weeks. Night driving is riskier: watch rest and speed.',
            route('gps.analytics', ['vehicle' => $vehicle->id]));
    }

    /**
     * Advice for a duty in progress: no break for too long, over-speeding just now.
     *
     * @return list<string>
     */
    public static function advice(Duty $duty): array
    {
        if ($duty->status !== DutyStatus::InProgress || $duty->actual_start_at === null) {
            return [];
        }
        $track = Track::between($duty->vehicle_id, CarbonImmutable::parse($duty->actual_start_at), CarbonImmutable::now());
        $advice = [];
        $stretch = Analytics::stretches($track['trips']);
        $current = end($stretch);
        if ($current && now()->getTimestamp() - $current['to']->getTimestamp() < Analytics::BREAK_MINUTES * 60
            && $current['minutes'] >= self::LONG_STRETCH_MINUTES) {
            $advice[] = 'Driving '.Track::duration($current['minutes']).' without a break. Stop for '.Analytics::BREAK_MINUTES.' minutes soon.';
        }
        $recent = array_filter($track['overspeeds'], fn ($o) => $o['from']->gte(now()->subMinutes(10)));
        if ($recent !== []) {
            $top = max(array_column($recent, 'speed'));
            $advice[] = "{$top} km/h in the last 10 minutes, over the ".Track::speedLimit().' km/h limit. Slow down.';
        }
        $eta = Maps::eta($duty);
        $late = $eta ? (int) $duty->planned_end_at->diffInMinutes($eta['at'], false) : 0;
        if ($late >= 15) {
            $advice[] = 'Running '.Track::duration($late).' late against the planned arrival ('.$duty->planned_end_at->copy()->timezone(Track::timezone())->format('g:i a').').';
        }

        return $advice;
    }

    /**
     * Day totals of $count days ending $skip days before today.
     *
     * @param  array<string, mixed>  $a
     * @return list<array<string, int|float>>
     */
    private static function lastDays(array $a, CarbonImmutable $today, int $skip, int $count): array
    {
        $dates = array_map(fn ($i) => $today->subDays($skip + $i)->toDateString(), range(0, $count - 1));

        return array_values(array_intersect_key($a['days'], array_flip($dates)));
    }

    /**
     * @param  list<string>  $items
     * @return Finding
     */
    private static function finding(string $rule, string $severity, Vehicle $vehicle, string $title, string $detail, ?string $link, array $items = []): array
    {
        return ['rule' => $rule, 'severity' => $severity, 'vehicle' => $vehicle->displayRegistration(), 'title' => $title, 'detail' => $detail, 'link' => $link, 'items' => $items];
    }
}
