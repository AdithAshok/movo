<?php

namespace Tests\Feature\Operations;

use App\Domain\Audit\AuditLog;
use App\Domain\Bookings\Models\Booking;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\Ledger\DriverAccounts;
use App\Domain\Operations\Models\Duty;
use App\Domain\Operations\Models\OdometerReading;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DutyTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Organization $organization;

    private Vehicle $winger;

    private Driver $suresh;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(now('Asia/Kolkata')->setDate(2026, 11, 24)->setTime(10, 0));
        $this->owner = $this->signInWithOrganization(['name' => 'Asha']);
        $this->organization = $this->owner->organizations()->first();
        [$this->winger, $this->suresh] = $this->inOrganization(fn () => [
            Vehicle::factory()->create(['registration_no' => 'KL07CD4521']),
            Driver::factory()->create(['name' => 'Suresh Kumar', 'licence_expiry' => '2030-01-01']),
        ]);
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    private function confirmedBooking(string $from = '2026-12-20 06:00', string $to = '2026-12-22 20:00'): Booking
    {
        return $this->inOrganization(fn () => Booking::factory()->create([
            'status' => 'confirmed', 'number' => 'BK/2026-27/'.random_int(1000, 9999),
            'pickup_at' => now()->parse($from, 'Asia/Kolkata')->utc(), 'return_at' => now()->parse($to, 'Asia/Kolkata')->utc(),
        ]));
    }

    /** @return array<string, mixed> */
    private function assignment(array $overrides = []): array
    {
        return array_merge(['vehicle_id' => $this->winger->id, 'driver_id' => $this->suresh->id,
            'planned_start_at' => '2026-12-20T06:00', 'planned_end_at' => '2026-12-22T20:00'], $overrides);
    }

    public function test_assigning_a_vehicle_and_driver_creates_a_numbered_duty(): void
    {
        $booking = $this->confirmedBooking();

        $this->post("/bookings/{$booking->id}/duties", $this->assignment())->assertRedirect("/bookings/{$booking->id}")->assertSessionHasNoErrors();

        $duty = $this->inOrganization(fn () => Duty::sole());
        $this->assertSame(['DS/2026-27/0001', 'assigned'], [$duty->number, $duty->status->value]);
        $this->assertSame('2026-12-20 00:30:00', $duty->planned_start_at->toDateTimeString());
        $this->get("/bookings/{$booking->id}")->assertSee('DS/2026-27/0001')->assertSee('Suresh Kumar');
    }

    public function test_double_booking_a_vehicle_or_driver_is_refused_with_the_clash_named(): void
    {
        $first = $this->confirmedBooking();
        $this->post("/bookings/{$first->id}/duties", $this->assignment());
        $second = $this->confirmedBooking('2026-12-22 10:00', '2026-12-23 20:00');

        $this->post("/bookings/{$second->id}/duties", $this->assignment(['planned_start_at' => '2026-12-22T10:00', 'planned_end_at' => '2026-12-23T20:00']))
            ->assertSessionHasErrors('assignment');
        $messages = session('errors')->get('assignment');
        $this->assertStringContainsString('KL 07 CD 4521 is already on DS/2026-27/0001', $messages[0]);
        $this->assertStringContainsString('Suresh Kumar is already driving DS/2026-27/0001', $messages[1]);

        // Back-to-back is fine, and a cancelled duty frees the vehicle.
        $this->post("/bookings/{$second->id}/duties", $this->assignment(['planned_start_at' => '2026-12-22T20:00', 'planned_end_at' => '2026-12-23T20:00']))
            ->assertSessionHasNoErrors();
        $this->assertSame(2, $this->inOrganization(fn () => Duty::count()));
    }

    public function test_inactive_vehicles_and_drivers_cannot_be_assigned(): void
    {
        $booking = $this->confirmedBooking();
        $this->inOrganization(fn () => $this->winger->update(['lifecycle_status' => 'inactive']));
        $this->inOrganization(fn () => $this->suresh->update(['status' => 'left']));

        $this->post("/bookings/{$booking->id}/duties", $this->assignment())->assertSessionHasErrors('assignment');
        $this->assertSame(0, $this->inOrganization(fn () => Duty::count()));
    }

    public function test_expired_licence_or_vehicle_documents_need_confirmation(): void
    {
        $booking = $this->confirmedBooking();
        $this->inOrganization(function () {
            $this->suresh->update(['licence_expiry' => '2026-12-21']);
            $this->winger->documents()->where('type', 'insurance')->sole()->update(['expires_on' => '2026-12-01']);
        });

        $this->post("/bookings/{$booking->id}/duties", $this->assignment())->assertSessionHasErrors('warnings');
        $warnings = session('errors')->get('warnings');
        $this->assertContains("Suresh Kumar's licence expires during the trip (21 Dec 2026).", $warnings);
        $this->assertContains('KL 07 CD 4521: Insurance expired on 01 Dec 2026.', $warnings);

        $this->post("/bookings/{$booking->id}/duties", $this->assignment(['confirm' => '1']))->assertSessionHasNoErrors();
        $this->assertSame(1, $this->inOrganization(fn () => Duty::count()));
    }

    public function test_start_and_end_record_odometer_readings_and_distance(): void
    {
        $booking = $this->confirmedBooking();
        $this->post("/bookings/{$booking->id}/duties", $this->assignment());
        $duty = $this->inOrganization(fn () => Duty::sole());
        $this->inOrganization(fn () => OdometerReading::factory()->create(['vehicle_id' => $this->winger->id, 'reading_km' => 48000]));

        $this->post("/duties/{$duty->id}/start", ['reading_km' => 47990])->assertSessionHasErrors(['reading_km' => 'The odometer cannot go back: the last reading for this vehicle was 48000 km.']);
        $this->post("/duties/{$duty->id}/start", ['reading_km' => 48213, 'read_at' => '2026-12-20T06:05', 'photo' => UploadedFile::fake()->image('odo.jpg')])->assertSessionHasNoErrors();

        $this->assertSame('on_trip', $this->inOrganization(fn () => $this->winger->fresh()->status()->value));
        $this->get('/dashboard/figures')->assertSee('On trip');

        $this->post("/duties/{$duty->id}/end", ['reading_km' => 48100])->assertSessionHasErrors('reading_km');
        $this->post("/duties/{$duty->id}/end", ['reading_km' => 60000])->assertSessionHasErrors(['reading_km' => 'That is more than 5000 km for one duty. Check the reading.']);
        $this->post("/duties/{$duty->id}/end", ['reading_km' => 48565, 'read_at' => '2026-12-22T19:40', 'customer_ack_name' => 'Ravi'])->assertSessionHasNoErrors();

        $duty = $this->inOrganization(fn () => $duty->fresh(['startReading', 'endReading']));
        $this->assertSame(['completed', 352, 'Ravi'], [$duty->status->value, $duty->kilometres(), $duty->customer_ack_name]);
        $this->assertNotNull($duty->startReading->photo_path);
        $this->get("/duties/{$duty->id}")->assertSee('352 km');
        $this->get("/duties/{$duty->id}/readings/{$duty->start_reading_id}/photo")->assertOk();
        $this->assertSame('available', $this->inOrganization(fn () => $this->winger->fresh()->status()->value));
    }

    public function test_slip_cancel_calendar_and_booking_completion(): void
    {
        $booking = $this->confirmedBooking();
        $this->post("/bookings/{$booking->id}/duties", $this->assignment());
        $duty = $this->inOrganization(fn () => Duty::sole());

        $slip = $this->get("/duties/{$duty->id}/slip")->assertOk();
        $this->assertStringStartsWith('%PDF', $slip->getContent());

        $this->get('/calendar?from=2026-12-19')->assertOk()->assertSee('KL 07 CD 4521')->assertSee('Suresh')
            ->assertSee('id="day-2026-12-19"', false);  // the phone day list
        $this->post("/bookings/{$booking->id}/complete")->assertSessionHasErrors(['booking' => 'Finish or cancel its duties first.']);

        $this->post("/duties/{$duty->id}/cancel", ['cancel_reason' => 'Vehicle changed'])->assertRedirect();
        $this->get('/calendar?from=2026-12-19')->assertSee('Confirmed bookings without a vehicle')->assertSee($booking->number);
        $this->post("/bookings/{$booking->id}/complete")->assertRedirect();
    }

    public function test_the_office_corrects_a_trip_the_driver_started_late_and_can_delete_it(): void
    {
        $booking = $this->confirmedBooking();
        $this->post("/bookings/{$booking->id}/duties", $this->assignment(['driver_pay' => '1500']));
        $duty = $this->inOrganization(fn () => Duty::sole());
        $this->post("/duties/{$duty->id}/start", ['reading_km' => 48100, 'read_at' => '2026-11-24T09:00'])->assertSessionHasNoErrors();

        // The trip really left the day before.
        $this->post("/duties/{$duty->id}/correct", ['start_at' => '2026-11-23T08:00', 'start_km' => 48000])->assertSessionHasErrors('reason');
        $this->post("/duties/{$duty->id}/correct", ['start_at' => '2026-11-23T08:00', 'start_km' => 48000, 'reason' => 'Driver opened the app a day late'])
            ->assertSessionHasNoErrors()->assertRedirect("/duties/{$duty->id}");
        $duty = $this->inOrganization(fn () => $duty->fresh(['startReading']));
        $this->assertSame(['2026-11-23 02:30:00', 48000], [$duty->actual_start_at->toDateTimeString(), $duty->startReading->reading_km]);
        $this->assertTrue($this->inOrganization(fn () => AuditLog::where('event', 'corrected')->where('description', 'Trip corrected: Driver opened the app a day late')->exists()));

        $this->post("/duties/{$duty->id}/end", ['reading_km' => 48300, 'read_at' => '2026-11-24T09:30'])->assertSessionHasNoErrors();
        $this->assertSame(1500.0, (float) $this->inOrganization(fn () => DriverAccounts::balance($this->suresh)) / -100);

        // The driver ended late: the office moves the end back and fixes the reading.
        $this->post("/duties/{$duty->id}/correct", ['start_at' => '2026-11-23T08:00', 'start_km' => 48000, 'end_at' => '2026-11-22T08:00', 'end_km' => 48250, 'reason' => 'x'])
            ->assertSessionHasErrors('end_at');
        $this->post("/duties/{$duty->id}/correct", ['start_at' => '2026-11-23T08:00', 'start_km' => 48000, 'end_at' => '2026-11-24T08:45', 'end_km' => 48250, 'reason' => 'Ended at the hotel'])
            ->assertSessionHasNoErrors();
        $this->assertSame(250, $this->inOrganization(fn () => (int) $duty->fresh(['startReading', 'endReading'])->kilometres()));

        // A Fleet Manager may correct but not delete.
        $manager = $this->addMember($this->organization, User::factory()->create(), 'Fleet Manager');
        $this->actingAs($manager)->delete("/duties/{$duty->id}", ['delete_reason' => 'x'])->assertForbidden();

        $this->actingAs($this->owner)->delete("/duties/{$duty->id}", [])->assertSessionHasErrors('delete_reason');
        $this->delete("/duties/{$duty->id}", ['delete_reason' => 'Entered twice'])->assertRedirect("/bookings/{$booking->id}");
        $this->inOrganization(function () use ($duty) {
            $this->assertSame([0, 1], [Duty::count(), Duty::withTrashed()->count()]);
            $this->assertSame(0, OdometerReading::where('duty_id', $duty->id)->count());
            $this->assertSame(0, DriverAccounts::balance($this->suresh));   // the trip pay was reversed
        });
        $this->get("/duties/{$duty->id}")->assertNotFound();
        $this->get('/calendar?from=2026-11-20')->assertDontSee($duty->number);
    }

    public function test_a_hire_out_trip_goes_with_another_operators_driver(): void
    {
        $booking = $this->confirmedBooking();
        $form = $this->assignment(['driver_id' => 'outside', 'driver_pay' => '1000']);

        $this->post("/bookings/{$booking->id}/duties", $form)->assertSessionHasErrors(['outside_name', 'outside_phone', 'outside_operator']);
        $this->post("/bookings/{$booking->id}/duties", $form + ['outside_name' => 'Biju', 'outside_phone' => '98470 22222', 'outside_operator' => 'Sree Travels'])
            ->assertSessionHasNoErrors();

        $duty = $this->inOrganization(fn () => Duty::with('driver')->sole());
        $this->assertSame(['Biju', 'Sree Travels', '+919847022222', null], [$duty->driver->name, $duty->driver->operator_name, $duty->driver->phone, $duty->driver_pay_minor]);
        $this->get("/duties/{$duty->id}")->assertSee('(from Sree Travels)');
        $this->get('/drivers')->assertDontSee('Biju');   // not one of ours

        // One of our drivers' numbers cannot be used as an outside driver.
        $this->inOrganization(fn () => $this->suresh->update(['phone' => '+919847033333']));
        $other = $this->confirmedBooking('2027-01-05 06:00', '2027-01-06 20:00');
        $this->post("/bookings/{$other->id}/duties", $this->assignment(['driver_id' => 'outside', 'planned_start_at' => '2027-01-05T06:00', 'planned_end_at' => '2027-01-06T20:00',
            'outside_name' => 'X', 'outside_phone' => '9847033333', 'outside_operator' => 'Y']))->assertSessionHasErrors('outside_phone');
    }

    public function test_permissions(): void
    {
        $booking = $this->confirmedBooking();

        $this->actingAs($this->addMember($this->organization, User::factory()->create(), 'Accountant'));
        $this->get('/calendar')->assertOk();
        $this->post("/bookings/{$booking->id}/duties", $this->assignment())->assertForbidden();

        $this->actingAs($this->addMember($this->organization, User::factory()->create(), 'Fleet Manager'));
        $this->post("/bookings/{$booking->id}/duties", $this->assignment())->assertSessionHasNoErrors();

        $this->actingAs($this->addMember($this->organization, User::factory()->create(), 'Driver'));
        $this->get('/calendar')->assertForbidden();
    }
}
