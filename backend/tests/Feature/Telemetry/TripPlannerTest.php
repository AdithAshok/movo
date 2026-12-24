<?php

namespace Tests\Feature\Telemetry;

use App\Domain\Bookings\Models\Booking;
use App\Domain\Bookings\Models\BookingStop;
use App\Domain\Bookings\Models\Quotation;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Operations\Enums\DutyStatus;
use App\Domain\Operations\Models\Duty;
use App\Domain\Operations\Models\OdometerReading;
use App\Domain\Telemetry\Insights;
use App\Domain\Telemetry\Maps;
use App\Domain\Telemetry\Models\VehiclePosition;
use App\Domain\Telemetry\TripShares;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use App\Livewire\Bookings\QuoteBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class TripPlannerTest extends TestCase
{
    use RefreshDatabase;

    /** Google's own example: (38.5, -120.2), (40.7, -120.95), (43.252, -126.453). */
    private const POLYLINE = '_p~iF~ps|U_ulLnnqC_mqNvxq`@';

    private Organization $organization;

    private Vehicle $winger;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->travelTo(CarbonImmutable::parse('2026-11-25 12:00', 'Asia/Kolkata'));
        $owner = $this->signInWithOrganization();
        $this->organization = $owner->organizations()->first();
        $this->organization->update(['timezone' => 'Asia/Kolkata']);
        $this->winger = $this->inOrganization(fn () => Vehicle::factory()->create(['registration_no' => 'KL18AJ8004', 'tank_litres' => 70]));
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    /** A Routes API answer: 900 km in 13 h with ₹450.50 of tolls, and a shorter alternative. */
    private function fakeGoogle(int $seconds = 46800): void
    {
        config(['services.google_maps.key' => 'test-key']);
        Http::fake([
            'routes.googleapis.com/*' => Http::response(['routes' => [
                ['distanceMeters' => 900000, 'duration' => "{$seconds}s", 'description' => 'NH 544', 'polyline' => ['encodedPolyline' => self::POLYLINE],
                    'travelAdvisory' => ['tollInfo' => ['estimatedPrice' => [['currencyCode' => 'INR', 'units' => '450', 'nanos' => 500000000]]]]],
                ['distanceMeters' => 880000, 'duration' => '50400s', 'description' => 'SH 19', 'polyline' => ['encodedPolyline' => self::POLYLINE]],
            ]]),
            'places.googleapis.com/*' => Http::response(['suggestions' => [
                ['placePrediction' => ['text' => ['text' => 'Munnar, Kerala, India']]], ['queryPrediction' => ['text' => ['text' => 'munnar tea']]],
            ]]),
        ]);
    }

    public function test_without_a_key_the_page_asks_for_one_and_calls_nobody(): void
    {
        $this->get('/plan?from=Kochi&to=Munnar')->assertOk()->assertSee('Add a Google Maps key')->assertSee('Places API (New)');
        $this->getJson('/plan/places?q=Munn&session=abc')->assertOk()->assertExactJson([]);
        Http::assertNothingSent();
    }

    public function test_a_long_trip_gets_breaks_a_night_halt_fuel_and_tolls(): void
    {
        $this->fakeGoogle();
        $this->inOrganization(fn () => Expense::factory()->create(['vehicle_id' => $this->winger->id, 'category' => 'fuel', 'litres' => 10, 'amount_minor' => 100000]));

        $response = $this->get('/plan?'.http_build_query(['from' => 'Kochi airport', 'to' => 'Bengaluru', 'depart' => '2026-11-26T06:00', 'vehicle' => $this->winger->id]))->assertOk();

        Http::assertSent(fn (Request $r) => $r->hasHeader('X-Goog-Api-Key', 'test-key') && $r['origin'] === ['address' => 'Kochi airport']
            && $r['computeAlternativeRoutes'] === true && $r['departureTime'] === '2026-11-26T00:30:00Z');
        $response->assertSee('NH 544')->assertSee('SH 19')->assertSee('₹450.50')->assertSee('Night halt')->assertSee('Create booking from this plan');

        $plan = $response->viewData('plan');
        // 13 h of driving: breaks at 2½, 5 and 7½ h, the night's halt at 10 h, a break at 12½ h. 4 × 15 min + 9 h rest.
        $this->assertSame([['break', 150], ['break', 300], ['break', 450], ['halt', 600], ['break', 750]], array_map(fn ($s) => [$s['kind'], $s['drive']], $plan['stops']));
        $this->assertSame('2026-11-26 08:30', $plan['stops'][0]['at']->format('Y-m-d H:i'));
        $this->assertSame('2026-11-27 05:00', $plan['arrival']->format('Y-m-d H:i'));
        // No full-tank fills yet: the default 10 km/L. 900 km = 90 L at ₹100. 80% of a 70 L tank is 560 km.
        $this->assertSame(['kmpl' => 10.0, 'measured' => false, 'litres' => 90.0, 'cost_minor' => 900000], $plan['fuel']);
        $this->assertSame([560], array_column($plan['fuel_stops'], 'km'));
    }

    public function test_stops_turn_off_alternatives_and_google_errors_are_shown(): void
    {
        config(['services.google_maps.key' => 'test-key']);
        Http::fake(['routes.googleapis.com/*' => Http::response(['error' => ['message' => 'API key not valid']], 400)]);

        $this->get('/plan?'.http_build_query(['from' => 'Kochi', 'to' => 'Munnar', 'stops' => "Thekkady\nAlleppey"]))->assertOk()
            ->assertSee('Google could not plan this route: API key not valid.');
        Http::assertSent(fn (Request $r) => $r['computeAlternativeRoutes'] === false && $r['intermediates'] === [['address' => 'Thekkady'], ['address' => 'Alleppey']]);
    }

    public function test_place_suggestions_go_through_the_server(): void
    {
        $this->fakeGoogle();

        $this->getJson('/plan/places?q=Munn&session=abc')->assertOk()->assertExactJson(['Munnar, Kerala, India']);
        Http::assertSent(fn (Request $r) => $r['input'] === 'Munn' && $r['sessionToken'] === 'abc' && $r['includedRegionCodes'] === ['in']);
        $this->getJson('/plan/places?q=M&session=abc')->assertUnprocessable();
    }

    public function test_a_plan_becomes_a_booking_and_its_first_quote_starts_from_the_km(): void
    {
        $this->get('/bookings/create?'.http_build_query(['pickup' => 'Kochi airport', 'drop' => 'Munnar', 'itinerary' => 'Thekkady', 'plan_km' => 512]))
            ->assertOk()->assertSee('value="Kochi airport"', false)->assertSee('Thekkady')->assertSee('name="plan_km" value="512"', false);

        $this->post('/bookings', ['new_customer_name' => 'Ravi Menon', 'new_customer_phone' => '98470 11111', 'pickup_at' => '2026-12-20T06:00',
            'return_at' => '2026-12-22T20:00', 'pickup_location' => 'Kochi airport', 'drop_location' => 'Munnar', 'itinerary' => 'Thekkady', 'passengers' => 8, 'vehicle_category' => 'van', 'plan_km' => 512])->assertRedirect();
        $booking = $this->inOrganization(fn () => Booking::sole());

        $this->inOrganization(fn () => Livewire::test(QuoteBuilder::class, ['booking' => $booking])->assertSet('estimatedKm', '512'));
        $this->get("/bookings/{$booking->id}")->assertSee('/plan?from=Kochi%20airport&amp;to=Munnar&amp;stops=Thekkady', false);
    }

    public function test_a_running_duty_gets_an_eta_and_running_late_advice(): void
    {
        $this->fakeGoogle(3600);   // an hour to go
        $duty = $this->inOrganization(function () {
            VehiclePosition::factory()->create(['vehicle_id' => $this->winger->id, 'fixed_at' => now()->subMinute(), 'latitude' => 10.1, 'longitude' => 76.4, 'speed_kmh' => 50, 'ignition' => true]);
            $booking = Booking::factory()->create(['drop_location' => 'Munnar']);

            return Duty::factory()->create(['vehicle_id' => $this->winger->id, 'booking_id' => $booking->id, 'status' => DutyStatus::InProgress,
                'actual_start_at' => now()->subHour(), 'planned_end_at' => now()->addMinutes(10)]);
        });

        $this->assertSame(['Running 50 m late against the planned arrival (12:10 pm).'], $this->inOrganization(fn () => Insights::advice($duty)));
        Http::assertSent(fn (Request $r) => $r['origin'] === ['location' => ['latLng' => ['latitude' => 10.1, 'longitude' => 76.4]]] && $r['destination'] === ['address' => 'Munnar']);

        $url = $this->inOrganization(fn () => TripShares::create($duty, false, auth()->user()));
        $this->get($url)->assertSee('About 900 km to go · arriving about 1:00 pm');
        Http::assertSentCount(1);   // the ETA is cached for 5 minutes
    }

    public function test_a_running_duty_shows_km_done_to_go_through_the_stops_left_and_the_expected_total(): void
    {
        config(['services.google_maps.key' => 'test-key']);
        Http::fake([
            'maps.googleapis.com/maps/api/geocode/*' => fn (Request $r) => Http::response(['results' => [['geometry' => ['location' => $r['address'] === 'Munnar' ? ['lat' => 10.09, 'lng' => 77.06] : ['lat' => 9.6, 'lng' => 77.16]]]]]),
            'routes.googleapis.com/*' => Http::response(['routes' => [['distanceMeters' => 110000, 'duration' => '10800s', 'polyline' => ['encodedPolyline' => self::POLYLINE]]]]),
        ]);
        $duty = $this->inOrganization(function () {
            $booking = Booking::factory()->create(['pickup_location' => 'Kochi', 'drop_location' => 'Kochi']);
            BookingStop::create(['booking_id' => $booking->id, 'position' => 1, 'place' => 'Munnar']);
            BookingStop::create(['booking_id' => $booking->id, 'position' => 2, 'place' => 'Thekkady']);
            foreach ([[now()->subHours(3), 9.98, 76.28, 1000], [now()->subHour(), 10.1, 77.05, 1130], [now()->subMinute(), 10.0, 77.0, 1150]] as [$at, $lat, $lng, $km]) {
                VehiclePosition::factory()->create(['vehicle_id' => $this->winger->id, 'fixed_at' => $at, 'latitude' => $lat, 'longitude' => $lng, 'device_km' => $km]);
            }

            Quotation::factory()->create(['booking_id' => $booking->id, 'estimated_km' => 240]);
            $duty = Duty::factory()->create(['vehicle_id' => $this->winger->id, 'booking_id' => $booking->id, 'status' => DutyStatus::InProgress,
                'actual_start_at' => now()->subHours(3)->subMinute()]);
            $duty->forceFill(['start_reading_id' => OdometerReading::factory()->create(['vehicle_id' => $this->winger->id, 'duty_id' => $duty->id])->id])->save();

            return $duty;
        });

        $this->get("/duties/{$duty->id}")->assertOk()
            ->assertSeeInOrder(['Planned km', '240 km', 'Ran so far (GPS)', '150 km', 'Still to go', '110 km', 'Now → Thekkady → Kochi', 'Expected total', '260 km']);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'routes') && $r['intermediates'] === [['address' => 'Thekkady']]);
    }

    public function test_a_failed_eta_is_not_asked_again_on_every_refresh(): void
    {
        config(['services.google_maps.key' => 'bad-key']);
        Http::fake(['routes.googleapis.com/*' => Http::response(['error' => ['message' => 'API key not valid']], 400)]);
        $duty = $this->inOrganization(function () {
            VehiclePosition::factory()->create(['vehicle_id' => $this->winger->id, 'fixed_at' => now()->subMinute(), 'latitude' => 10.1, 'longitude' => 76.4]);

            return Duty::factory()->create(['vehicle_id' => $this->winger->id, 'booking_id' => Booking::factory()->create(['drop_location' => 'Munnar'])->id,
                'status' => DutyStatus::InProgress, 'actual_start_at' => now()->subHour()]);
        });

        $this->assertNull($this->inOrganization(fn () => Maps::eta($duty)));
        $this->assertNull($this->inOrganization(fn () => Maps::eta($duty)));
        Http::assertSentCount(1);
    }

    public function test_polylines_decode(): void
    {
        $this->assertSame([[38.5, -120.2], [40.7, -120.95], [43.252, -126.453]], Maps::decode(self::POLYLINE));
        $this->assertSame([], Maps::decode(''));
    }
}
