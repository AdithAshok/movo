<?php

namespace Tests\Feature\Telemetry;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\Operations\Enums\DutyStatus;
use App\Domain\Operations\Models\Duty;
use App\Domain\People\Models\Driver;
use App\Domain\Telemetry\Models\TripShare;
use App\Domain\Telemetry\Models\VehiclePosition;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TripShareTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private Duty $duty;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-25 12:00', 'Asia/Kolkata'));
        $this->owner = $this->signInWithOrganization();
        $this->organization = $this->owner->organizations()->first();
        $this->organization->update(['timezone' => 'Asia/Kolkata', 'name' => 'Hill Tours']);
        $this->duty = $this->inOrganization(function () {
            $vehicle = Vehicle::factory()->create(['registration_no' => 'KL18AJ8004']);
            $at = fn (string $time) => CarbonImmutable::parse("2026-11-25 {$time}", 'Asia/Kolkata')->utc();
            // 09:00 is before the duty: never shown. 10:05, 10:30 and 11:58 are during it.
            foreach (['09:00' => 10.0, '10:05' => 11.1, '10:30' => 11.2, '11:58' => 11.3] as $time => $lat) {
                VehiclePosition::factory()->create(['vehicle_id' => $vehicle->id, 'fixed_at' => $at($time), 'latitude' => $lat, 'longitude' => 75.7, 'speed_kmh' => 42, 'ignition' => true]);
            }

            return Duty::factory()->create([
                'vehicle_id' => $vehicle->id, 'status' => DutyStatus::InProgress, 'actual_start_at' => $at('10:00'),
                'planned_start_at' => $at('10:00'), 'planned_end_at' => $at('18:00'),
                'driver_id' => Driver::factory()->create(['name' => 'Suresh Kumar', 'phone' => '+919876543210'])->id,
            ]);
        });
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    /** Make a link from the duty page and return its URL. */
    private function share(array $form = []): string
    {
        $response = $this->post("/duties/{$this->duty->id}/share", $form)->assertRedirect("/duties/{$this->duty->id}");

        return $response->getSession()->get('share_url');
    }

    /** A passenger: signed out, with no organisation chosen. */
    private function asPassenger(): void
    {
        auth()->guard('web')->logout();
        app(CurrentOrganization::class)->set(null);
    }

    private function setDuty(array $attributes): void
    {
        $this->inOrganization(fn () => $this->duty->forceFill($attributes)->save());
    }

    public function test_a_passenger_sees_the_route_only_from_the_duty_start(): void
    {
        $url = $this->share();
        $this->get("/duties/{$this->duty->id}")->assertSee('Sharing is on')->assertSee('wa.me/?text=', false);
        $this->asPassenger();

        $this->get($url)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Your trip is on the way')->assertSee('KL 18 AJ 8004')->assertSee('Suresh Kumar')->assertSee('Hill Tours')
            ->assertDontSee('98765')->assertSee('42 km/h');
        $data = $this->getJson("{$url}/data")->assertOk()->assertJsonPath('state', 'live')->json('points');
        $this->assertSame([[11.1, 75.7], [11.2, 75.7], [11.3, 75.7]], $data);
        $this->assertSame(1, $this->inOrganization(fn () => TripShare::sole()->view_count));
    }

    public function test_the_driver_phone_shows_only_when_ticked(): void
    {
        $url = $this->share(['show_driver_phone' => '1']);
        $this->asPassenger();

        $this->get($url)->assertSee('tel:+919876543210', false);
    }

    public function test_before_the_start_the_page_waits_without_a_position(): void
    {
        $this->setDuty(['status' => DutyStatus::Accepted, 'actual_start_at' => null]);
        $url = $this->share();
        $this->asPassenger();

        $this->get($url)->assertOk()->assertSee('has not started yet')->assertDontSee('data-route-map', false);
        $this->getJson("{$url}/data")->assertJsonPath('state', 'pending')->assertJsonPath('points', []);
    }

    public function test_the_link_ends_with_the_duty_when_turned_off_and_when_it_expires(): void
    {
        $url = $this->share();
        $this->setDuty(['status' => DutyStatus::Completed, 'actual_end_at' => now()]);
        $this->get($url)->assertOk()->assertSee('This trip has ended')->assertDontSee('KL 18 AJ 8004')->assertDontSee('Suresh');
        $this->getJson("{$url}/data")->assertJsonPath('state', 'ended')->assertJsonPath('points', []);

        $this->setDuty(['status' => DutyStatus::InProgress, 'actual_end_at' => null]);
        $this->get($url)->assertSee('Your trip is on the way');
        $this->post("/duties/{$this->duty->id}/share/off")->assertSessionHas('status', fn ($s) => str_contains($s, 'turned off'));
        $this->get($url)->assertSee('This trip has ended');

        $second = $this->share();
        $this->travelTo(CarbonImmutable::parse('2026-11-26 18:01', 'Asia/Kolkata'));   // planned end + 24 h
        $this->get($second)->assertSee('This trip has ended');
    }

    public function test_an_unknown_token_is_not_found_and_an_ended_duty_cannot_be_shared(): void
    {
        $this->get('/t/'.str_repeat('a', 43))->assertNotFound();

        $this->setDuty(['status' => DutyStatus::Completed, 'actual_end_at' => now()]);
        $this->post("/duties/{$this->duty->id}/share")->assertSessionHasErrors('share');
        $this->assertSame(0, $this->inOrganization(fn () => TripShare::count()));
    }

    public function test_drivers_share_only_their_own_duty_and_office_staff_need_the_permission(): void
    {
        $suresh = $this->addMember($this->organization, User::factory()->create(), 'Driver');
        $this->inOrganization(fn () => $this->duty->driver->forceFill(['user_id' => $suresh->id])->save());
        $other = $this->inOrganization(fn () => Duty::factory()->create(['status' => DutyStatus::Accepted]));

        $this->actingAs($suresh);
        $this->get("/my/duties/{$this->duty->id}")->assertSee('Share live location');
        $this->post("/my/duties/{$this->duty->id}/share")->assertRedirect("/my/duties/{$this->duty->id}")->assertSessionHas('share_url');
        $this->post("/my/duties/{$other->id}/share")->assertNotFound();
        $this->post("/my/duties/{$this->duty->id}/share/off")->assertSessionHas('status', 'Location sharing turned off.');

        $this->actingAs($this->addMember($this->organization, User::factory()->create(), 'Accountant'));
        $this->get("/duties/{$this->duty->id}")->assertOk()->assertDontSee('Share live location');
        $this->post("/duties/{$this->duty->id}/share")->assertForbidden();
    }

    public function test_a_link_cannot_point_at_another_organisations_duty(): void
    {
        $foreign = app(CurrentOrganization::class)->runAs($this->createOrganization(), fn () => Duty::factory()->create());

        $this->expectException(QueryException::class);
        $this->inOrganization(fn () => TripShare::factory()->create(['duty_id' => $foreign->id]));
    }
}
