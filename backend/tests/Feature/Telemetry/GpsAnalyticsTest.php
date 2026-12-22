<?php

namespace Tests\Feature\Telemetry;

use App\Domain\Expenses\Models\Expense;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Operations\Enums\DutyStatus;
use App\Domain\Operations\Models\Duty;
use App\Domain\People\Models\Driver;
use App\Domain\Telemetry\Analytics;
use App\Domain\Telemetry\Maps;
use App\Domain\Telemetry\Models\GpsTracker;
use App\Domain\Telemetry\Models\Place;
use App\Domain\Telemetry\Models\VehiclePosition;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class GpsAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Vehicle $winger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-25 12:00', 'Asia/Kolkata'));
        $owner = $this->signInWithOrganization();
        $this->organization = $owner->organizations()->first();
        $this->organization->update(['timezone' => 'Asia/Kolkata']);
        $this->winger = $this->inOrganization(fn () => Vehicle::factory()->create(['registration_no' => 'KL18AJ8004', 'tank_litres' => 70]));
        $this->inOrganization(fn () => GpsTracker::factory()->create(['vehicle_id' => $this->winger->id]));
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    /**
     * Mon 23 and Tue 24 Nov, IST. Parked at the garage (11.600, 75.700) overnight; engine on 08:00;
     * drives 08:01–08:20 at 40 km/h to the airport (11.700, 75.800); parked there 08:21–09:29, engine on 09:30;
     * drives back 09:31–09:50; parked at the garage from 09:51. The counter adds 0.6 km a moving minute: 12 km each way.
     * On the 24th the 08:00–10:00 drive is duty work for Suresh.
     */
    private function seedDays(): void
    {
        $this->inOrganization(function () {
            $km = 1000.0;
            $fix = function (CarbonImmutable $at, float $lat, float $lng, int $speed, bool $ign, bool $moved) use (&$km) {
                $km += $moved ? 0.6 : 0;
                VehiclePosition::factory()->create(['vehicle_id' => $this->winger->id, 'fixed_at' => $at->utc(), 'latitude' => $lat, 'longitude' => $lng,
                    'speed_kmh' => $speed, 'ignition' => $ign, 'device_km' => $km]);
            };
            $fix(CarbonImmutable::parse('2026-11-22 20:00', 'Asia/Kolkata'), 11.600, 75.700, 0, false, false);
            foreach (['2026-11-23', '2026-11-24'] as $date) {
                $at = fn (string $time) => CarbonImmutable::parse("{$date} {$time}", 'Asia/Kolkata');
                $fix($at('08:00'), 11.600, 75.700, 0, true, false);
                for ($m = 1; $m <= 20; $m++) {
                    $fix($at('08:00')->addMinutes($m), 11.600 + $m / 1000, 75.700, 40, true, $m > 1);
                }
                $fix($at('08:21'), 11.700, 75.800, 0, false, true);
                $fix($at('09:30'), 11.700, 75.800, 0, true, false);
                for ($m = 31; $m <= 50; $m++) {
                    $fix($at('09:00')->addMinutes($m), 11.699 - ($m - 31) / 1000, 75.800, 40, true, $m > 31);
                }
                $fix($at('09:51'), 11.600, 75.700, 0, false, true);
            }
            Duty::factory()->create(['vehicle_id' => $this->winger->id, 'status' => DutyStatus::Completed,
                'driver_id' => Driver::factory()->create(['name' => 'Suresh Kumar'])->id,
                'actual_start_at' => CarbonImmutable::parse('2026-11-24 08:00', 'Asia/Kolkata')->utc(),
                'actual_end_at' => CarbonImmutable::parse('2026-11-24 10:00', 'Asia/Kolkata')->utc()]);
        });
    }

    /** @return array<string, mixed> */
    private function analytics(string $query = 'from=2026-11-23&to=2026-11-24'): array
    {
        return $this->get("/gps/analytics?{$query}")->assertOk()->viewData('a');
    }

    public function test_pages_work_with_a_cache_that_serializes(): void
    {
        // Dev and production cache in the database, which unserializes no objects (cache.serializable_classes = false).
        config(['cache.default' => 'file']);
        Cache::flush();
        $this->seedDays();

        foreach ([1, 2] as $visit) {   // the second visit reads what the first one cached
            $this->get('/gps/analytics?from=2026-11-23&to=2026-11-24')->assertOk()->assertSee('Suresh Kumar');
            $this->get('/insights')->assertOk();
            $this->get('/dashboard/figures')->assertOk()->assertSee('GPS this week');
        }
        Cache::flush();
    }

    public function test_places_use_patterns_idling_and_driver_scores(): void
    {
        $this->seedDays();
        $this->inOrganization(fn () => Expense::factory()->create(['vehicle_id' => $this->winger->id, 'category' => 'fuel', 'litres' => 10,
            'amount_minor' => 100000, 'spent_on' => '2026-11-20']));   // ₹100 a litre

        $a = $this->analytics();

        $this->assertSame(48.0, $a['totals']['km']);
        $this->assertSame(4, $a['totals']['trips']);
        $this->assertSame(['days' => 2, 'used' => 2, 'idle_days' => 0, 'driving_per_day' => 40], $a['use']);
        // Engine on standing 08:00–08:01 and 09:30–09:31 each day: 4 min × 0.8 L/h × ₹100.
        $this->assertSame(['minutes' => 4, 'litres' => 0.1, 'price_minor' => 10000, 'cost_minor' => 533], $a['idling']);

        // Garage: Mon 00:00–08:01, Mon 09:51–Tue 08:01 (one stop, though midnight cuts the days) and Tue 09:51–24:00;
        // airport: 08:21–09:31 each day. The garage is where it sleeps.
        [$garage, $airport] = $a['places']['top'];
        $this->assertSame([3, 2 * 481 + 2 * 849, 2], [$garage['visits'], $garage['minutes'], $garage['nights']]);
        $this->assertSame([2, 140], [$airport['visits'], $airport['minutes']]);
        $this->assertSame($garage['key'], $a['places']['base']['key']);

        // Trips start at 08 and 09 on Monday and Tuesday.
        $this->assertSame([1, 1, 1, 1], [$a['patterns']['grid'][1][8], $a['patterns']['grid'][1][9], $a['patterns']['grid'][2][8], $a['patterns']['grid'][2][9]]);
        $this->assertSame(4, array_sum(array_map('array_sum', $a['patterns']['grid'])));
        $this->assertSame([12.0, 20], [$a['patterns']['average_km'], $a['patterns']['average_minutes']]);

        // Suresh's duty: 40 min driving, 2 min idling (2/42 = 4.8% × 0.5 → 2 points), no night, no long stretch.
        [$suresh] = $a['drivers'];
        $this->assertSame(['Suresh Kumar', 1, 24.0, 40, 2, 0, 0, 20, 98], [$suresh['driver']->name, $suresh['duties'], $suresh['km'], $suresh['driving'],
            $suresh['idle'], $suresh['overspeed'], $suresh['night'], $suresh['longest'], $suresh['score']]);
    }

    public function test_naming_places_shows_journeys_and_names_in_the_route_history(): void
    {
        $this->seedDays();
        $this->post('/gps/places', ['name' => 'Garage', 'latitude' => 11.6, 'longitude' => 75.7, 'is_base' => 1])->assertSessionHasNoErrors();
        $this->post('/gps/places', ['name' => 'Kochi airport', 'latitude' => 11.7, 'longitude' => 75.8])->assertSessionHasNoErrors();
        $this->post('/gps/places', ['name' => '', 'latitude' => 11.7, 'longitude' => 75.8])->assertSessionHasErrors('name');

        $a = $this->analytics();
        $this->assertSame('Garage', $a['places']['top'][0]['place']->name);
        $this->assertNull($a['places']['base']);   // already marked as the base
        $this->assertSame([['name' => 'Garage → Kochi airport', 'count' => 2, 'usual_minutes' => 20], ['name' => 'Kochi airport → Garage', 'count' => 2, 'usual_minutes' => 20]],
            $a['patterns']['journeys']);

        $this->get("/gps/{$this->winger->id}/history?date=2026-11-24")->assertOk()->assertSee('Kochi airport');
        // The trip planner's "your past trips took…" matches typed names to named places, any case.
        $this->assertSame(20, $this->inOrganization(fn () => Maps::pastJourney($this->winger, 'garage ', 'Kochi Airport')));
        $this->assertNull($this->inOrganization(fn () => Maps::pastJourney($this->winger, 'Garage', 'Munnar')));

        $airport = $this->inOrganization(fn () => Place::where('name', 'Kochi airport')->sole());
        $this->delete("/gps/places/{$airport->id}")->assertSessionHas('status');
        $this->assertSame(['Garage'], $this->inOrganization(fn () => Place::pluck('name')->all()));

        // Marking a named place as the base renames and marks it; it does not add a second place there.
        $this->inOrganization(fn () => Place::query()->update(['is_base' => false]));
        $this->post('/gps/places', ['name' => 'Home garage', 'latitude' => 11.6005, 'longitude' => 75.7, 'is_base' => 1])->assertSessionHasNoErrors();
        $this->assertSame([['Home garage', true]], $this->inOrganization(fn () => Place::get()->map(fn (Place $p) => [$p->name, $p->is_base])->all()));
    }

    public function test_fuel_km_per_litre_between_full_tanks_and_fills_that_look_wrong(): void
    {
        $this->inOrganization(function () {
            foreach ([['2026-11-01', 40, true, 1000], ['2026-11-10', 40, true, 1400], ['2026-11-15', 40, true, 1800],
                ['2026-11-20', 50, true, 2200], ['2026-11-22', 80, false, 2300]] as [$date, $litres, $full, $gpsKm]) {
                $expense = Expense::factory()->create(['vehicle_id' => $this->winger->id, 'category' => 'fuel', 'litres' => $litres,
                    'amount_minor' => $litres * 10000, 'spent_on' => $date, 'full_tank' => $full]);
                $expense->forceFill(['gps_km' => $gpsKm])->save();
            }
        });

        $fuel = $this->analytics('from=2026-10-27&to=2026-11-25')['fuel'];

        $this->assertSame([null, 10.0, 10.0, 8.0, null], array_column($fuel['fills'], 'kmpl'));
        $this->assertSame(10.0, $fuel['median_kmpl']);
        $this->assertSame([null, 1000, 1000, 1250, null], array_column($fuel['fills'], 'per_km_minor'));   // ₹100 a litre ÷ km per litre
        $this->assertSame([[], [], [], ['Km per litre more than 15% below usual (10)'],
            ['More than the tank holds (70 L)', 'More litres than 100 km since the last full tank needs']], array_column($fuel['fills'], 'flags'));
        $this->assertSame([250.0, 2500000, 2], [$fuel['litres'], $fuel['amount_minor'], $fuel['flagged']]);
        $this->assertNull($fuel['per_km_minor']);   // no GPS km in the period
    }

    public function test_a_trip_cut_at_midnight_is_joined_back(): void
    {
        $at = fn (string $time) => CarbonImmutable::parse($time, 'Asia/Kolkata');
        $monday = [['from' => $at('2026-11-23 23:30'), 'to' => $at('2026-11-24 00:00'), 'minutes' => 30, 'km' => 20.0, 'max_speed' => 60, 'start' => 'a', 'end' => 'b', 'duty' => null]];
        $tuesday = [['from' => $at('2026-11-24 00:00'), 'to' => $at('2026-11-24 00:45'), 'minutes' => 45, 'km' => 30.04, 'max_speed' => 80, 'start' => 'b', 'end' => 'c', 'duty' => null],
            ['from' => $at('2026-11-24 09:00'), 'to' => $at('2026-11-24 09:10'), 'minutes' => 10, 'km' => 5.0, 'max_speed' => 40, 'start' => 'c', 'end' => 'd', 'duty' => null]];

        $trips = Analytics::append(Analytics::append([], $monday), $tuesday);

        $this->assertSame([[75, 50.0, 80, 'a', 'c'], [10, 5.0, 40, 'c', 'd']], array_map(fn ($t) => [$t['minutes'], $t['km'], $t['max_speed'], $t['start'], $t['end']], $trips));
        $this->assertSame('2026-11-24 00:45', $trips[0]['to']->format('Y-m-d H:i'));
        // A real drive 23:50–00:11 is one trip of the period, though each day's report has its half.
        $this->inOrganization(function () use ($at) {
            for ($m = 0; $m <= 21; $m++) {
                VehiclePosition::factory()->create(['vehicle_id' => $this->winger->id, 'fixed_at' => $at('2026-11-23 23:50')->addMinutes($m)->utc(),
                    'latitude' => 11.6 + $m / 1000, 'longitude' => 75.7, 'speed_kmh' => $m < 21 ? 40 : 0, 'ignition' => $m < 21, 'device_km' => 1000 + $m * 0.6]);
            }
        });
        $a = $this->analytics();
        $this->assertSame([1, 1, 1], [$a['totals']['trips'], $a['days']['2026-11-23']['trips'], $a['days']['2026-11-24']['trips']]);
        $this->assertSame(21, $a['patterns']['longest']['minutes']);

        // Not touching: nothing is joined.
        $this->assertCount(2, Analytics::append($monday, array_slice($tuesday, 1)));
    }

    public function test_score_breaks_and_night_minutes(): void
    {
        // 10% of driving over the limit: −20; 3 h 30 m without a break: −10.
        $this->assertSame(['score' => 70, 'factors' => ['Over-speeding' => 20, 'Engine on, standing' => 0, 'Night driving' => 0, 'Long stretches without a break' => 10]],
            Analytics::score(600, 0, 60, 0, 210));
        $this->assertSame(100, Analytics::score(0, 0, 0, 0, 0)['score']);

        $at = fn (string $time) => CarbonImmutable::parse($time, 'Asia/Kolkata');
        $this->assertSame(90, Analytics::nightMinutes($at('2026-11-24 21:00'), $at('2026-11-24 23:30')));
        $this->assertSame(60, Analytics::nightMinutes($at('2026-11-24 04:00'), $at('2026-11-24 06:00')));
        $this->assertSame(420, Analytics::nightMinutes($at('2026-11-24 21:00'), $at('2026-11-25 06:00')));

        $trip = fn (string $from, string $to) => ['from' => $at("2026-11-24 {$from}"), 'to' => $at("2026-11-24 {$to}")];
        // A 10-minute stop is not a break: 08:00–10:40 runs on; the 20-minute stop at 10:40 is.
        $this->assertSame(160, Analytics::longestStretch([$trip('08:00', '09:00'), $trip('09:10', '10:40'), $trip('11:00', '11:30')]));
    }

    public function test_the_page_renders_and_needs_a_tracker(): void
    {
        $this->seedDays();
        $this->get('/gps/analytics?from=2026-11-23&to=2026-11-24')->assertOk()->assertSee('Places it stops at')->assertSee('Suresh Kumar')->assertSee('Mark as base');
        $this->inOrganization(fn () => GpsTracker::query()->delete());
        $this->get('/gps/analytics')->assertOk()->assertSee('No vehicle has a GPS tracker yet');
    }
}
