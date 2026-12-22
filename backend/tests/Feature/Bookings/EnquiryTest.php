<?php

namespace Tests\Feature\Bookings;

use App\Domain\Bookings\Models\Booking;
use App\Domain\Bookings\Models\BookingFollowUp;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\Operations\Models\Duty;
use App\Domain\Parties\Models\Party;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Enquiries from anyone, review by bookings.review, postpone/prepone, overlaps, calendar and follow-ups. */
class EnquiryTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Asia/Kolkata')->setDate(2026, 11, 24)->setTime(10, 0));
        $this->owner = $this->signInWithOrganization(['name' => 'Asha']);
        $this->organization = $this->owner->organizations()->first();
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    private function member(string $role): User
    {
        return $this->addMember($this->organization, User::factory()->create(['name' => "Test {$role}"]), $role);
    }

    /** @return array<string, mixed> */
    private function enquiry(array $overrides = []): array
    {
        return array_merge([
            'new_customer_name' => 'Ravi Menon', 'new_customer_phone' => '98470 11111',
            'pickup_at' => '2026-12-20T06:00', 'return_at' => '2026-12-22T20:00',
            'pickup_location' => 'Kochi Airport', 'passengers' => 8,
        ], $overrides);
    }

    public function test_a_driver_sends_an_enquiry_that_waits_for_review_and_sees_its_status(): void
    {
        $driver = $this->member('Driver');
        $this->inOrganization(fn () => Driver::factory()->create(['user_id' => $driver->id]));
        $this->actingAs($driver);

        $this->get('/bookings/create')->assertOk()->assertSee('Send enquiry')->assertDontSee('Choose an existing customer');
        $this->post('/bookings', $this->enquiry())->assertRedirect('/bookings/create');

        $booking = $this->inOrganization(fn () => Booking::sole());
        $this->assertSame('pending', $booking->status->value);
        $this->assertSame($driver->id, $booking->created_by);
        $this->assertNull($booking->reviewed_by);

        $this->get('/bookings/create')->assertSee($booking->number)->assertSee('Waiting for review');
        $this->get("/bookings/{$booking->id}")->assertForbidden();
        $this->get('/my/duties')->assertSee('Add an enquiry');
    }

    public function test_a_sender_who_cannot_see_customers_reuses_an_existing_number_without_learning_whose_it_is(): void
    {
        $existing = $this->inOrganization(fn () => Party::factory()->create(['name' => 'Old Customer', 'phone' => '+919847011111']));
        $this->actingAs($this->member('Driver'));

        $this->post('/bookings', $this->enquiry(['new_customer_name' => 'Someone else']))->assertSessionHasNoErrors();

        $booking = $this->inOrganization(fn () => Booking::sole());
        $this->assertSame($existing->id, $booking->party_id);
        $this->assertSame(1, $this->inOrganization(fn () => Party::count()));
        $this->get('/bookings/create')->assertDontSee('Old Customer');

        // The reviewer still sees the name the sender typed, next to whose number it was.
        $this->assertStringContainsString('Sent with customer name “Someone else”; this number already belonged to Old Customer.', $booking->notes);
    }

    public function test_a_number_that_belongs_to_a_supplier_makes_them_a_customer_too_and_the_typed_name_is_kept(): void
    {
        $supplier = $this->inOrganization(fn () => Party::factory()->create(['name' => 'Sree Travels', 'phone' => '+919847022222',
            'is_customer' => false, 'is_supplier' => true]));
        $this->actingAs($this->member('Driver'));

        $this->post('/bookings', $this->enquiry(['new_customer_name' => 'Anil Kumar', 'new_customer_phone' => '98470 22222', 'notes' => 'Two big bags.']));

        $booking = $this->inOrganization(fn () => Booking::sole());
        $this->assertSame($supplier->id, $booking->party_id);
        $this->assertTrue($supplier->refresh()->is_customer);
        $this->assertSame("Sent with customer name “Anil Kumar”; this number already belonged to Sree Travels.\nTwo big bags.", $booking->notes);
    }

    public function test_the_same_name_with_different_spacing_or_case_adds_no_note(): void
    {
        $this->inOrganization(fn () => Party::factory()->create(['name' => 'Ravi Menon', 'phone' => '+919847011111']));
        $this->actingAs($this->member('Driver'));

        $this->post('/bookings', $this->enquiry(['new_customer_name' => '  ravi menon ']));

        $this->assertNull($this->inOrganization(fn () => Booking::sole())->notes);
    }

    public function test_a_reviewer_approves_or_rejects_and_others_cannot(): void
    {
        $driver = $this->member('Driver');
        $this->actingAs($driver)->post('/bookings', $this->enquiry());
        $this->post('/bookings', $this->enquiry(['pickup_at' => '2026-12-27T06:00', 'return_at' => '2026-12-28T20:00']));
        [$first, $second] = $this->inOrganization(fn () => Booking::orderBy('id')->get()->all());

        $this->actingAs($this->member('Fleet Manager'))->post("/bookings/{$first->id}/approve")->assertForbidden();

        $this->actingAs($this->owner);
        $this->inOrganization(fn () => Vehicle::factory()->create());   // the dashboard shows its tiles once there is a fleet
        $this->get('/dashboard/figures')->assertSee('Enquiries to review');
        $this->get("/bookings/{$first->id}")->assertSee('Waiting for review')->assertSee('Sent by Test Driver')->assertSee('Approve');

        $this->post("/bookings/{$first->id}/approve")->assertRedirect();
        $first->refresh();
        $this->assertSame('enquiry', $first->status->value);
        $this->assertSame($this->owner->id, $first->reviewed_by);

        $this->post("/bookings/{$second->id}/reject")->assertSessionHasErrors('reject_reason');
        $this->post("/bookings/{$second->id}/reject", ['reject_reason' => 'Winger is booked those days.'])->assertRedirect();
        $this->assertSame('rejected', $second->refresh()->status->value);
        $this->post("/bookings/{$second->id}/cancel", ['cancel_reason' => 'x'])->assertStatus(422);   // rejected, not cancellable

        $this->actingAs($driver)->get('/bookings/create')->assertSee('Rejected')->assertSee('Winger is booked those days.');
    }

    public function test_people_who_can_see_bookings_but_not_review_send_enquiries_for_review_too(): void
    {
        $this->actingAs($this->member('Fleet Manager'));

        $this->post('/bookings', $this->enquiry());

        $booking = $this->inOrganization(fn () => Booking::sole());
        $this->assertSame('pending', $booking->status->value);
        $this->get("/bookings/{$booking->id}")->assertOk()->assertSee('Waiting for review')->assertDontSee('Reject enquiry');
    }

    public function test_postponing_moves_the_assigned_duty_and_a_clash_changes_nothing(): void
    {
        [$booking, $duty, $vehicle] = $this->inOrganization(function () {
            $vehicle = Vehicle::factory()->create();
            $booking = Booking::factory()->create(['status' => 'confirmed']);   // 4–6 Dec, 06:00–20:00 India time
            $duty = Duty::factory()->create(['booking_id' => $booking->id, 'vehicle_id' => $vehicle->id,
                'planned_start_at' => $booking->pickup_at, 'planned_end_at' => $booking->return_at]);

            return [$booking, $duty, $vehicle];
        });

        $this->post("/bookings/{$booking->id}/reschedule", ['pickup_at' => '2026-12-06T06:00', 'return_at' => '2026-12-08T20:00'])
            ->assertSessionHasErrors('schedule_reason');
        $this->post("/bookings/{$booking->id}/reschedule", [
            'pickup_at' => '2026-12-06T06:00', 'return_at' => '2026-12-08T20:00', 'schedule_reason' => 'Flight moved.',
        ])->assertSessionHasNoErrors();

        $booking->refresh();
        $this->assertSame('postponed', $booking->schedule_change);
        $this->assertSame('2026-12-04 00:30:00', $booking->previous_pickup_at->toDateTimeString());
        $this->assertSame('2026-12-06 00:30:00', $booking->pickup_at->toDateTimeString());
        $this->assertSame('2026-12-06 00:30:00', $duty->refresh()->planned_start_at->toDateTimeString());
        $this->assertSame('2026-12-08 14:30:00', $duty->planned_end_at->toDateTimeString());
        $this->get("/bookings/{$booking->id}")->assertSee('Postponed')->assertSee('Flight moved.');

        // Another duty holds the vehicle on 1–2 Dec: preponing onto it is refused and nothing moves.
        $this->inOrganization(fn () => Duty::factory()->create(['vehicle_id' => $vehicle->id, 'driver_id' => Driver::factory(),
            'planned_start_at' => now()->setDate(2026, 12, 1)->setTime(0, 30), 'planned_end_at' => now()->setDate(2026, 12, 2)->setTime(14, 30)]));
        $this->post("/bookings/{$booking->id}/reschedule", [
            'pickup_at' => '2026-12-01T06:00', 'return_at' => '2026-12-03T20:00', 'schedule_reason' => 'Customer wants earlier.',
        ])->assertSessionHasErrors('booking');

        $this->assertSame('postponed', $booking->refresh()->schedule_change);
        $this->assertSame('2026-12-06 00:30:00', $booking->pickup_at->toDateTimeString());
        $this->assertSame('2026-12-06 00:30:00', $duty->refresh()->planned_start_at->toDateTimeString());
    }

    public function test_preponing_is_labelled_and_finished_trips_cannot_move(): void
    {
        $booking = $this->inOrganization(fn () => Booking::factory()->create(['status' => 'quoted']));

        $this->post("/bookings/{$booking->id}/reschedule", ['pickup_at' => '2026-12-03T06:00', 'return_at' => '2026-12-06T20:00', 'schedule_reason' => 'Earlier.']);
        $this->assertSame('preponed', $booking->refresh()->schedule_change);

        $booking->forceFill(['status' => 'completed'])->save();
        $this->post("/bookings/{$booking->id}/reschedule", ['pickup_at' => '2026-12-10T06:00', 'return_at' => '2026-12-11T20:00', 'schedule_reason' => 'x'])
            ->assertSessionHasErrors('booking');
    }

    public function test_overlapping_trips_show_on_the_enquiry_and_the_calendar(): void
    {
        [$confirmed, $enquiry] = $this->inOrganization(function () {
            Vehicle::factory()->create();   // one vehicle, like Wenza
            $confirmed = Booking::factory()->create(['status' => 'confirmed', 'number' => 'BK/2026-27/0007']);
            $enquiry = Booking::factory()->create(['status' => 'pending', 'number' => 'BK/2026-27/0008',
                'pickup_at' => $confirmed->pickup_at->copy()->addDay(), 'return_at' => $confirmed->return_at->copy()->addDay()]);
            Booking::factory()->create(['status' => 'cancelled', 'number' => 'BK/2026-27/0009']);   // not a clash

            return [$confirmed, $enquiry];
        });

        $this->get("/bookings/{$enquiry->id}")->assertSee('Other trips on these dates')->assertSee('BK/2026-27/0007')
            ->assertDontSee('BK/2026-27/0009')->assertSee('1 of 1 vehicle already taken')->assertSee('No vehicle is free');

        $this->get('/calendar?from=2026-12-03')->assertOk()->assertSee('Trips')
            ->assertSee('BK/2026-27/0007')->assertSee('BK/2026-27/0008')->assertDontSee('BK/2026-27/0009')   // full numbers are in each trip's tooltip
            ->assertSee('Clash: more trips than vehicles.');
    }

    public function test_follow_ups_are_added_shown_when_due_and_marked_done(): void
    {
        $booking = $this->inOrganization(function () {
            Vehicle::factory()->create();

            return Booking::factory()->create();
        });

        $this->post("/bookings/{$booking->id}/follow-ups", ['due_at' => '2026-11-24T09:00'])->assertSessionHasErrors('note');
        $this->post("/bookings/{$booking->id}/follow-ups", ['due_at' => '2026-11-24T09:00', 'note' => 'Call Ravi about Munnar.'])->assertRedirect();
        $this->post("/bookings/{$booking->id}/follow-ups", ['due_at' => '2026-11-30T09:00', 'note' => 'Next week, not due yet.']);

        $this->get('/dashboard/figures')->assertSee('Follow-ups due')->assertSee('Call Ravi about Munnar.')->assertDontSee('Next week, not due yet.');
        $this->get("/bookings/{$booking->id}")->assertSee('Overdue')->assertSee('Next week, not due yet.');

        $followUp = $this->inOrganization(fn () => BookingFollowUp::orderBy('id')->first());
        $this->post("/bookings/{$booking->id}/follow-ups/{$followUp->id}/done")->assertRedirect();
        $this->assertNotNull($followUp->refresh()->done_at);
        $this->get('/dashboard/figures')->assertDontSee('Call Ravi about Munnar.');
    }
}
