<?php

namespace Tests\Feature\Telemetry;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\Operations\Enums\DutyStatus;
use App\Domain\Operations\Models\Duty;
use App\Domain\Operations\Models\OdometerReading;
use App\Domain\Telemetry\Gps;
use App\Domain\Telemetry\Models\GpsTracker;
use App\Domain\Telemetry\Models\Place;
use App\Domain\Telemetry\Models\VehiclePosition;
use App\Domain\Telemetry\Notifications\MovementAlert;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use App\Livewire\Telemetry\LiveMap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class GpsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private Vehicle $winger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 24)->setTime(5, 0));
        $this->owner = $this->signInWithOrganization();
        $this->organization = $this->owner->organizations()->first();
        $this->winger = $this->inOrganization(fn () => Vehicle::factory()->create(['registration_no' => 'KL18AJ8004']));
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    /** Navilap's reply, as seen from the real API on 24 Nov 2026. */
    private function navilap(array $overrides = [], int $minutesAgo = 1): array
    {
        return ['code' => 0, 'status' => 'SUCCESS', 'data' => [array_merge([
            'speed' => 0, 'latitude' => 11.666262, 'longitude' => 75.730284, 'ignition' => false, 'totalGpsDuration' => 51752,
            'totalGpsOdometer' => 367.7743, 'vehicleNo' => 'KL18AJ8004', 'timestamp' => now()->subMinutes($minutesAgo)->getTimestampMs(),
            'alias' => 'Wenza', 'imei' => '861329080190268', 'vehicleStatus' => 'Unreachable', 'direction' => 123, 'unrStatus' => true,
        ], $overrides)]];
    }

    private function tracker(): GpsTracker
    {
        return $this->inOrganization(fn () => GpsTracker::factory()->create(['vehicle_id' => $this->winger->id, 'credential' => 'kl18aj8004']));
    }

    public function test_connecting_a_tracker_in_settings_checks_it_at_once_and_keeps_the_login_encrypted(): void
    {
        Http::fake(['navilap.com/*' => Http::response($this->navilap())]);

        $this->get(route('gps.settings'))->assertOk()->assertSee('KL 18 AJ 8004')->assertSee('Not connected');
        $this->put(route('gps.settings.update', $this->winger), ['provider' => 'navilap', 'credential' => 'kl18aj8004', 'is_active' => '1'])
            ->assertRedirect(route('gps.settings'))->assertSessionHas('status', fn ($s) => str_starts_with($s, 'Connected.'));

        Http::assertSent(fn ($request) => $request->hasHeader('username', 'kl18aj8004'));
        $this->assertNotSame('kl18aj8004', DB::table('gps_trackers')->value('credential'));
        $position = $this->inOrganization(fn () => VehiclePosition::sole());
        $this->assertSame([11.666262, 75.730284, 0, 123, false, 367.774], [$position->latitude, $position->longitude, $position->speed_kmh, $position->heading, $position->ignition, $position->device_km]);
        $this->assertSame(['totalGpsDuration' => 51752, 'vehicleStatus' => 'Unreachable', 'unrStatus' => true], $position->extra);   // other readings kept, identity fields not
        $this->get(route('gps.settings'))->assertSee('Parked', false);
    }

    public function test_a_wrong_login_is_saved_but_reported(): void
    {
        Http::fake(['navilap.com/*' => Http::response(['code' => 1, 'status' => 'FAILED', 'data' => []])]);

        $this->put(route('gps.settings.update', $this->winger), ['provider' => 'navilap', 'credential' => 'wrong', 'is_active' => '1'])
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'could not get a position'));

        $this->assertSame('Navilap did not return a position for this username.', $this->inOrganization(fn () => GpsTracker::sole()->last_error));
        $this->get(route('gps.settings'))->assertSee('Not working');
    }

    public function test_navilaps_one_call_a_minute_limit_is_not_an_error(): void
    {
        Http::fake(['navilap.com/*' => Http::response(['code' => 406, 'msg' => 'FAIL', 'status' => 'Too many api hit, Api hit accept after 1 minutes from previous hit'])]);

        $this->put(route('gps.settings.update', $this->winger), ['provider' => 'navilap', 'credential' => 'kl18aj8004', 'is_active' => '1'])
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'one check a minute'));

        $this->assertNull($this->inOrganization(fn () => GpsTracker::sole()->last_error));
    }

    public function test_settings_reject_an_unknown_gps_company(): void
    {
        $this->put(route('gps.settings.update', $this->winger), ['provider' => 'acme', 'credential' => 'x'])->assertSessionHasErrors('provider');
    }

    public function test_a_login_covering_other_vehicles_only_is_refused(): void
    {
        Http::fake(['navilap.com/*' => Http::response(['status' => 'SUCCESS', 'data' => [
            $this->navilap(['vehicleNo' => 'KL01AA0001'])['data'][0], $this->navilap(['vehicleNo' => 'KL01AA0002'])['data'][0],
        ]])]);
        $tracker = $this->tracker();

        $this->assertFalse($this->inOrganization(fn () => Gps::pollOne($tracker)));
        $this->assertSame('This Navilap username has no vehicle KL 18 AJ 8004.', $tracker->fresh()->last_error);
    }

    public function test_polling_keeps_one_copy_of_a_repeated_fix_and_runs_at_most_once_a_minute(): void
    {
        Http::fake(['navilap.com/*' => Http::response($this->navilap())]);
        $this->tracker();

        $this->assertSame(1, $this->inOrganization(fn () => Gps::poll()));
        $this->assertSame(0, $this->inOrganization(fn () => Gps::poll()));   // throttled
        Cache::flush();
        $this->assertSame(0, $this->inOrganization(fn () => Gps::poll()));   // same fix again
        $this->assertSame(1, $this->inOrganization(fn () => VehiclePosition::count()));
        Http::assertSentCount(2);
    }

    public function test_the_scheduled_command_polls_each_organisation(): void
    {
        Http::fake(['navilap.com/*' => Http::response($this->navilap())]);
        $this->tracker();

        $this->artisan('movo:poll-gps')->expectsOutput('New positions: 1')->assertSuccessful();
    }

    public function test_state_tells_moving_standing_parked_and_not_reporting_apart(): void
    {
        $at = fn (int $minutes, array $attrs = []) => new VehiclePosition(['fixed_at' => now()->subMinutes($minutes), 'speed_kmh' => 0, 'ignition' => false, ...$attrs]);

        $this->assertSame('none', Gps::state(null));
        $this->assertSame('moving', Gps::state($at(1, ['speed_kmh' => 42, 'ignition' => true])));
        $this->assertSame('idle', Gps::state($at(1, ['ignition' => true])));
        $this->assertSame('parked', Gps::state($at(1)));
        $this->assertSame('parked', Gps::state($at(900)));                       // asleep with the ignition off
        $this->assertSame('stale', Gps::state($at(30, ['speed_kmh' => 50, 'ignition' => true])));   // lost while driving
    }

    public function test_moving_with_no_duty_alerts_once_an_hour_and_not_during_a_duty(): void
    {
        Notification::fake();
        $tracker = $this->tracker();
        $poll = function (int $minute) use ($tracker) {
            Http::fake(['navilap.com/*' => Http::response($this->navilap(['speed' => 38, 'ignition' => true, 'timestamp' => now()->subSeconds(30)->getTimestampMs()]))]);

            return $this->inOrganization(fn () => Gps::pollOne($tracker->fresh()));
        };

        $poll(0);
        Notification::assertSentTo($this->owner, MovementAlert::class, fn ($n) => $n->toArray($this->owner)['title'] === 'KL 18 AJ 8004 is moving with no duty running');
        $this->travel(10)->minutes();
        $poll(10);
        Notification::assertSentToTimes($this->owner, MovementAlert::class, 1);

        $this->travel(2)->hours();
        $this->inOrganization(fn () => Duty::factory()->create(['vehicle_id' => $this->winger->id, 'status' => DutyStatus::InProgress, 'actual_start_at' => now()->subHour()]));
        $poll(130);
        Notification::assertSentToTimes($this->owner, MovementAlert::class, 1);
    }

    public function test_gps_km_on_a_duty_starts_from_the_last_parked_fix_and_skips_a_counter_reset(): void
    {
        $duty = $this->inOrganization(function () {
            $duty = Duty::factory()->create(['vehicle_id' => $this->winger->id, 'status' => DutyStatus::Completed,
                'actual_start_at' => now()->subHours(5), 'actual_end_at' => now()->subHour()]);
            $start = OdometerReading::factory()->create(['vehicle_id' => $this->winger->id, 'duty_id' => $duty->id, 'reading_km' => 48000]);
            $end = OdometerReading::factory()->create(['vehicle_id' => $this->winger->id, 'duty_id' => $duty->id, 'reading_km' => 48150]);
            $duty->forceFill(['start_reading_id' => $start->id, 'end_reading_id' => $end->id])->save();
            foreach ([[600, 300.0], [290, 300.0], [200, 360.0], [150, 2.0], [100, 82.0], [30, 999.0]] as [$minutesAgo, $km]) {
                VehiclePosition::factory()->create(['vehicle_id' => $this->winger->id, 'fixed_at' => now()->subMinutes($minutesAgo), 'device_km' => $km]);
            }

            return $duty;
        });

        // 300 → 300 → 360 (+60), reset to 2, → 82 (+80); the fix after the duty is not counted.
        $this->assertSame(140, $this->inOrganization(fn () => Gps::dutyKm($duty)));
        $this->assertFalse(Gps::kmMismatch(140, 150));
        $this->assertTrue(Gps::kmMismatch(120, 150));
        $this->get(route('duties.show', $duty))->assertOk()->assertSee('GPS distance')->assertSee('140 km');
    }

    public function test_the_live_map_draws_every_vehicle_with_its_last_two_hours_and_named_places(): void
    {
        Http::fake(['navilap.com/*' => Http::response('', 406)]);   // the vendor says "too soon": only saved positions are drawn
        $this->tracker();
        $this->inOrganization(function () {
            Place::factory()->create(['name' => 'Garage']);
            foreach ([150 => 11.0, 90 => 11.1, 30 => 11.2, 1 => 11.3] as $minutesAgo => $lat) {   // 150 minutes ago is outside the trail
                VehiclePosition::factory()->create(['vehicle_id' => $this->winger->id, 'fixed_at' => now()->subMinutes($minutesAgo), 'latitude' => $lat, 'longitude' => 75.7, 'speed_kmh' => 40, 'ignition' => true]);
            }
        });

        $fleet = $this->inOrganization(fn () => Livewire::test(LiveMap::class)->viewData('fleet'));

        $this->assertSame($this->winger->id, $fleet['selected']);
        $this->assertSame([['id' => $this->winger->id, 'reg' => 'KL 18 AJ 8004', 'lat' => 11.3, 'lng' => 75.7, 'label' => '40 km/h', 'tone' => 'success',
            'trail' => [[11.1, 75.7], [11.2, 75.7], [11.3, 75.7]], 't' => now()->subMinute()->timestamp]], $fleet['vehicles']);
        $this->assertSame(['Garage'], array_column($fleet['places'], 'name'));
    }

    public function test_the_live_map_names_where_the_vehicle_is_asking_google_once_per_area(): void
    {
        config(['services.google_maps.key' => 'server-key']);
        Http::fake([
            'navilap.com/*' => Http::response('', 406),
            'maps.googleapis.com/maps/api/geocode/*' => Http::response(['status' => 'OK', 'results' => [
                ['address_components' => [['long_name' => 'PNP Road', 'types' => ['route']], ['long_name' => 'Puthuppanam', 'types' => ['sublocality_level_1', 'sublocality']]]],
                ['address_components' => [['long_name' => 'Vadakara', 'types' => ['locality', 'political']]]],
            ]]),
        ]);
        $this->tracker();
        $this->inOrganization(fn () => VehiclePosition::factory()->create(['vehicle_id' => $this->winger->id, 'fixed_at' => now()->subMinute(), 'latitude' => 11.5937, 'longitude' => 75.588]));

        $this->inOrganization(fn () => Livewire::test(LiveMap::class)->assertSee('Near PNP Road, Puthuppanam, Vadakara')->call('$refresh')->assertSee('Near PNP Road, Puthuppanam, Vadakara'));
        Http::assertSentCount(1 + Http::recorded(fn ($request) => str_contains($request->url(), 'navilap'))->count());   // the second look came from the cache

        // Inside one of the business's own places: its name, no lookup.
        $this->inOrganization(fn () => Place::factory()->create(['name' => 'Wenza garage', 'latitude' => 11.5937, 'longitude' => 75.588, 'radius_m' => 200]));
        $this->inOrganization(fn () => Livewire::test(LiveMap::class)->assertSee('At Wenza garage'));
    }

    public function test_the_live_map_shows_tracked_vehicles_to_those_allowed(): void
    {
        Http::fake(['navilap.com/*' => Http::response($this->navilap(['speed' => 42, 'ignition' => true]))]);
        $this->tracker();

        $this->get(route('gps.index'))->assertOk()->assertSee('Live map');
        Livewire::test(LiveMap::class)->assertSee('KL 18 AJ 8004')->assertSee('Moving')->assertSee('data-fleet-map', false)->assertSee('42 km/h')
            // Phone search and filter buttons.
            ->assertSee('Moving 1')->assertSee('Parked 0')
            ->set('show', 'parked')->assertSee('0 vehicles')
            ->set('show', 'all')->set('search', 'kl18aj')->assertSee('1 vehicle')
            ->set('search', 'nobody')->assertSee('No vehicle matches');
        $this->get(route('vehicles.show', $this->winger))->assertSee('See on the live map');

        $accountant = $this->addMember($this->organization, User::factory()->create(), 'Accountant');
        $this->actingAs($accountant)->get(route('gps.index'))->assertForbidden();
        $this->get(route('gps.settings'))->assertForbidden();
    }
}
