<?php

namespace Tests\Feature\Telemetry;

use App\Domain\Bookings\Models\Booking;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\Telemetry\Gps;
use App\Domain\Telemetry\Models\GpsTracker;
use App\Domain\Telemetry\Models\Place;
use App\Domain\Telemetry\Notifications\GpsAlert;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class GpsAlertsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private Vehicle $winger;

    private GpsTracker $tracker;

    /** @var array<string, mixed> what the fake tracker company answers next */
    private array $reply = [];

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        // One fake for the whole test: a second Http::fake would not replace the first answer.
        Http::fake(['navilap.com/*' => fn () => Http::response($this->reply), 'routes.googleapis.com/*' => Http::response(['routes' => [
            ['distanceMeters' => 23400, 'duration' => '2460s', 'polyline' => ['encodedPolyline' => '']]]])]);
        $this->travelTo(now()->setDate(2026, 11, 24)->setTime(5, 0));
        $this->owner = $this->signInWithOrganization();
        $this->organization = $this->owner->organizations()->first();
        [$this->winger, $this->tracker] = $this->inOrganization(function () {
            $winger = Vehicle::factory()->create(['registration_no' => 'KL18AJ8004']);

            return [$winger, GpsTracker::factory()->create(['vehicle_id' => $winger->id, 'credential' => 'kl18aj8004'])];
        });
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    /** The tracker reports a fix taken $secondsAgo before now. */
    private function fix(float $lat, float $lng, int $speed, bool $ignition, int $secondsAgo = 20): void
    {
        $this->reply = ['code' => 0, 'status' => 'SUCCESS', 'data' => [[
            'speed' => $speed, 'latitude' => $lat, 'longitude' => $lng, 'ignition' => $ignition, 'vehicleNo' => 'KL18AJ8004',
            'timestamp' => now()->subSeconds($secondsAgo)->getTimestampMs(), 'direction' => 0,
        ]]];
        $this->inOrganization(fn () => Gps::pollOne($this->tracker->fresh()));
    }

    /** @return list<string> titles of the GPS alerts the owner received */
    private function alerts(): array
    {
        return Notification::sent($this->owner, GpsAlert::class)->map(fn (GpsAlert $n) => $n->toArray($this->owner)['title'])->values()->all();
    }

    public function test_arriving_at_and_leaving_a_place_with_alerts_on(): void
    {
        $this->inOrganization(function () {
            Place::factory()->create(['name' => 'Kochi airport', 'latitude' => 10.152, 'longitude' => 76.392, 'radius_m' => 300, 'alert_on_visit' => true]);
            Place::factory()->create(['name' => 'Garage', 'latitude' => 10.2, 'longitude' => 76.392, 'radius_m' => 300]);   // alerts off
        });

        $this->fix(10.152, 76.392, 0, false);
        $this->travel(5)->minutes();
        $this->fix(10.1536, 76.392, 3, true);    // about 180 m: wobbling inside, still there
        $this->travel(5)->minutes();
        $this->fix(10.17, 76.392, 40, true);     // 2 km away: left
        $this->travel(5)->minutes();
        $this->fix(10.2, 76.392, 0, false);      // at the garage: alerts are off there

        $this->assertSame(['KL 18 AJ 8004 arrived at Kochi airport', 'KL 18 AJ 8004 left Kochi airport'], $this->alerts());

        // The owner turns alerts on and off on GPS analytics.
        $garage = $this->inOrganization(fn () => Place::where('name', 'Garage')->sole());
        $this->post(route('places.alerts', $garage))->assertSessionHas('status', fn ($s) => str_starts_with($s, 'Alerts on'));
        $this->assertTrue($garage->fresh()->alert_on_visit);
    }

    public function test_engine_running_while_parked_alerts_once_per_stop(): void
    {
        $this->fix(10.0, 76.3, 45, true);
        foreach ([5, 10, 15, 20, 25] as $minute) {   // standing with the engine on
            $this->travel(5)->minutes();
            $this->fix(10.0, 76.3, 0, true);
        }
        $this->assertSame(['KL 18 AJ 8004 has its engine running while parked'], $this->alerts());

        $this->travel(5)->minutes();
        $this->fix(10.05, 76.3, 40, true);   // drives on
        foreach ([5, 10, 15, 20, 25] as $minute) {   // and idles again at the next stop
            $this->travel(5)->minutes();
            $this->fix(10.05, 76.3, 0, true);
        }
        $this->assertCount(2, $this->alerts());
    }

    public function test_a_tracker_that_stops_reporting_with_the_engine_on_alerts_once(): void
    {
        $this->fix(10.0, 76.3, 40, true, secondsAgo: 30 * 60);   // the vendor keeps repeating a fix from half an hour ago
        Cache::flush();
        $this->inOrganization(fn () => Gps::poll());
        $this->assertSame(["KL 18 AJ 8004's tracker stopped reporting"], $this->alerts());

        Cache::flush();
        $this->inOrganization(fn () => Gps::poll());
        $this->assertCount(1, $this->alerts());

        // Parked with the ignition off and asleep: normal, no alert.
        $this->travel(1)->hours();
        $this->fix(10.0, 76.3, 0, false, secondsAgo: 30 * 60);
        Cache::flush();
        $this->inOrganization(fn () => Gps::poll());
        $this->assertCount(1, $this->alerts());
    }

    public function test_the_nearest_vehicles_to_a_pickup_come_from_google_routes(): void
    {
        config()->set('services.google_maps.key', 'server-key');
        $this->fix(10.0, 76.3, 0, false);
        $booking = $this->inOrganization(fn () => Booking::factory()->create(['status' => 'confirmed', 'pickup_location' => 'Kochi Airport',
            'pickup_at' => now()->addDay(), 'return_at' => now()->addDays(2)]));

        $this->get(route('bookings.show', $booking))->assertOk()->assertSee('Find the nearest vehicles to the pickup')->assertDontSee('23.4 km');
        $this->get(route('bookings.show', [$booking, 'nearest' => 1]))->assertOk()
            ->assertSee('Nearest to Kochi Airport')->assertSee('KL 18 AJ 8004')->assertSee('23.4 km · 41 m away')->assertSee('Free');
    }
}
