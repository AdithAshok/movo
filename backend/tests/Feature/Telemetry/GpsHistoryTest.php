<?php

namespace Tests\Feature\Telemetry;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\Operations\Enums\DutyStatus;
use App\Domain\Operations\Models\Duty;
use App\Domain\Telemetry\Models\GpsDay;
use App\Domain\Telemetry\Models\GpsTracker;
use App\Domain\Telemetry\Models\Place;
use App\Domain\Telemetry\Models\VehiclePosition;
use App\Domain\Telemetry\Track;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GpsHistoryTest extends TestCase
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
        $this->winger = $this->inOrganization(fn () => Vehicle::factory()->create(['registration_no' => 'KL18AJ8004']));
        $this->inOrganization(fn () => GpsTracker::factory()->create(['vehicle_id' => $this->winger->id]));
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    /**
     * 24 Nov, IST. Parked overnight; 08:00 engine on; drives 08:01–08:30 with a 2-minute pause at 08:15;
     * engine on standing 08:31–08:40; parked; drives 09:31–09:40 (95 km/h 09:33–09:35) inside a duty; parked.
     * The odometer counter adds 0.6 km for every minute that starts moving.
     */
    private function seedDay(string $date = '2026-11-24'): void
    {
        $this->inOrganization(function () use ($date) {
            $at = fn (string $time) => CarbonImmutable::parse("{$date} {$time}", 'Asia/Kolkata');
            $fixes = [[$at('00:00')->subHours(2), 0, false]];   // parked the evening before
            $fixes[] = [$at('08:00'), 0, true];
            for ($m = 1; $m <= 30; $m++) {
                $fixes[] = [$at('08:00')->addMinutes($m), in_array($m, [15, 16], true) ? 0 : 40, true];
            }
            for ($m = 31; $m <= 40; $m++) {
                $fixes[] = [$at('08:00')->addMinutes($m), 0, true];
            }
            $fixes[] = [$at('08:41'), 0, false];
            $fixes[] = [$at('09:30'), 0, true];
            for ($m = 31; $m <= 40; $m++) {
                $fixes[] = [$at('09:00')->addMinutes($m), in_array($m, [33, 34, 35], true) ? 95 : 40, true];
            }
            $fixes[] = [$at('09:41'), 0, false];

            $km = 1000.0;
            foreach ($fixes as $i => [$time, $speed, $ignition]) {
                $km += $i > 0 && $fixes[$i - 1][1] > 0 ? 0.6 : 0;
                VehiclePosition::factory()->create(['vehicle_id' => $this->winger->id, 'fixed_at' => $time->utc(), 'speed_kmh' => $speed,
                    'ignition' => $ignition, 'device_km' => $km, 'latitude' => 11.6 + $i / 1000, 'longitude' => 75.7]);
            }
            Duty::factory()->create(['vehicle_id' => $this->winger->id, 'status' => DutyStatus::Completed,
                'actual_start_at' => $at('09:00')->utc(), 'actual_end_at' => $at('10:00')->utc()]);
        });
    }

    public function test_a_day_splits_into_trips_stops_over_speeding_and_time_totals(): void
    {
        $this->seedDay();

        $day = $this->inOrganization(fn () => Track::day($this->winger->id, '2026-11-24'));

        $this->assertSame(['km' => 22.8, 'km_no_duty' => 16.8, 'moving' => 38, 'idle' => 14, 'parked' => 1388, 'no_data' => 0,
            'max_speed' => 95, 'overspeeds' => 1, 'trips' => 2, 'speed_limit' => 80], $day['totals']);
        $this->assertSame([['08:01', '08:31', 16.8, 40, null], ['09:31', '09:41', 6.0, 95, $this->inOrganization(fn () => Duty::sole()->number)]],
            array_map(fn ($t) => [$t['from']->format('H:i'), $t['to']->format('H:i'), $t['km'], $t['max_speed'], $t['duty']], $day['trips']));
        $this->assertSame([['00:00', '08:01', 1], ['08:31', '09:31', 11], ['09:41', '00:00', 0]],   // the 2-minute pause stays inside the trip
            array_map(fn ($s) => [$s['from']->format('H:i'), $s['to']->format('H:i'), $s['idle_minutes']], $day['stops']));
        $this->assertSame(['09:33', 3, 95], [$day['overspeeds'][0]['from']->format('H:i'), $day['overspeeds'][0]['minutes'], $day['overspeeds'][0]['speed']]);
        $this->assertCount(55, $day['points']);   // with the evening-before fix the day starts from
    }

    public function test_gaps_without_fixes_are_no_data_unless_parked_with_the_ignition_off(): void
    {
        $this->inOrganization(function () {
            $at = fn (string $time) => CarbonImmutable::parse("2026-11-24 {$time}", 'Asia/Kolkata')->utc();
            VehiclePosition::factory()->create(['vehicle_id' => $this->winger->id, 'fixed_at' => $at('10:00'), 'speed_kmh' => 50, 'ignition' => true, 'device_km' => 10]);
            VehiclePosition::factory()->create(['vehicle_id' => $this->winger->id, 'fixed_at' => $at('11:00'), 'speed_kmh' => 0, 'ignition' => false, 'device_km' => 40]);
        });

        $totals = $this->inOrganization(fn () => Track::day($this->winger->id, '2026-11-24')['totals']);

        // Nothing before 10:00, and the hour after it lost contact while driving; parked after 11:00.
        $this->assertSame([600 + 60, 30.0, 780], [$totals['no_data'], $totals['km'], $totals['parked']]);
        $this->assertSame(1440, $this->inOrganization(fn () => Track::day($this->winger->id, '2026-11-20')['totals']['no_data']));
    }

    public function test_route_history_and_the_gps_report_show_the_day(): void
    {
        $this->seedDay();
        $this->inOrganization(fn () => Place::factory()->create(['name' => 'Kalpetta stand', 'latitude' => 11.632, 'longitude' => 75.7, 'radius_m' => 300]));

        $this->get(route('gps.history', [$this->winger, 'date' => '2026-11-24']))->assertOk()
            ->assertSee('Route history · KL 18 AJ 8004')->assertSee('data-route-map', false)->assertSee('16.8 km')
            ->assertSee('No duty running')->assertSee('95 km/h')->assertSee('8:01 am');
        config()->set('services.google_maps.browser_key', null);   // a laptop .env may have one
        $this->get(route('gps.history', [$this->winger, 'date' => '2026-11-24', 'vehicle' => $this->winger->id]))->assertOk()
            ->assertSee('data-playback', false)->assertSee('&quot;playback&quot;:[[', false)   // playback controls and one fix per row
            ->assertDontSee('google-maps-key', false);   // no browser key: the free map
        $csv = $this->get(route('gps.history.csv', [$this->winger, 'date' => '2026-11-24']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Time,Latitude,Longitude,"Speed (km/h)",Ignition,Place,"Km so far"', $csv);
        $this->assertStringContainsString('2026-11-24 08:01', $csv);
        config()->set('services.google_maps.browser_key', 'browser-key-1');
        $this->get(route('gps.history', [$this->winger, 'date' => '2026-11-24']))->assertSee('<meta name="google-maps-key" content="browser-key-1">', false);
        $this->get(route('gps.history', [$this->winger, 'date' => '2026-12-31']))->assertOk()->assertSee('Wednesday, 25 Nov 2026');   // no future days

        $this->get(route('gps.report', ['from' => '2026-11-23', 'to' => '2026-11-25']))->assertOk()
            ->assertSee('GPS report')->assertSee('Tue, 24 Nov')->assertSee('22.8')->assertSee('16.8')->assertSee('KL 18 AJ 8004')
            ->assertSee('<td class="small">Kalpetta stand</td>', false);   // the hour standing after the first drive
        $this->get(route('gps.report', ['from' => '2026-01-01', 'to' => '2026-11-25']))->assertOk()->assertSee('at most 62 days');

        $accountant = $this->addMember($this->organization, User::factory()->create(), 'Accountant');
        $this->actingAs($accountant)->get(route('gps.history', $this->winger))->assertForbidden();
        $this->get(route('gps.report'))->assertForbidden();
    }

    public function test_the_over_speed_limit_is_an_organisation_setting(): void
    {
        $this->seedDay();

        $this->put(route('gps.settings.limits'), ['speed_limit_kmh' => 100])->assertRedirect(route('gps.settings'));
        $this->organization->refresh();
        $this->assertSame(0, $this->inOrganization(fn () => Track::day($this->winger->id, '2026-11-24')['totals']['overspeeds']));
        $this->put(route('gps.settings.limits'), ['speed_limit_kmh' => 5])->assertSessionHasErrors('speed_limit_kmh');
    }

    public function test_old_positions_are_deleted_after_their_day_totals_are_saved(): void
    {
        $this->seedDay('2025-11-10');
        $this->inOrganization(fn () => VehiclePosition::factory()->create(['vehicle_id' => $this->winger->id, 'fixed_at' => now()->subHour()]));

        $this->artisan('movo:prune-gps')->assertSuccessful();

        $this->assertSame(1, $this->inOrganization(fn () => VehiclePosition::count()));
        $saved = $this->inOrganization(fn () => GpsDay::where('date', '2025-11-10')->sole());
        $this->assertSame(22.8, $saved->totals['km']);
        $this->get(route('gps.report', ['from' => '2025-11-09', 'to' => '2025-11-11']))->assertOk()->assertSee('22.8');
    }
}
