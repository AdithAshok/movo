<?php

namespace Tests\Feature\Bookings;

use App\Domain\Bookings\Models\Booking;
use App\Domain\Bookings\Models\Quotation;
use App\Domain\Bookings\Models\RateCard;
use App\Domain\Identity\Models\User;
use App\Domain\Parties\Models\Party;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use App\Livewire\Bookings\QuoteBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

class BookingTest extends TestCase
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
        $this->inOrganization(fn () => RateCard::factory()->create(['name' => 'Winger standard']));
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    /** @return array<string, mixed> */
    private function enquiry(array $overrides = []): array
    {
        return array_merge([
            'new_customer_name' => 'Ravi Menon', 'new_customer_phone' => '98470 11111',
            'pickup_at' => '2026-12-20T06:00', 'return_at' => '2026-12-22T20:00',
            'pickup_location' => 'Kochi Airport', 'drop_location' => '', 'itinerary' => "Munnar\n\nThekkady\n",
            'passengers' => 8, 'vehicle_category' => 'van',
        ], $overrides);
    }

    public function test_an_enquiry_creates_the_customer_and_a_numbered_booking(): void
    {
        $this->post('/bookings', $this->enquiry())->assertRedirect();

        $booking = $this->inOrganization(fn () => Booking::with('stops', 'customer')->sole());
        $this->assertSame('BK/2026-27/0001', $booking->number);
        $this->assertSame('enquiry', $booking->status->value);
        $this->assertSame('Ravi Menon', $booking->customer->name);
        $this->assertSame('+919847011111', $booking->customer->phone);
        $this->assertSame(['Munnar', 'Thekkady'], $booking->stops->pluck('place')->all());
        $this->assertSame('2026-12-20 00:30:00', $booking->pickup_at->toDateTimeString());   // 06:00 in Kochi, stored in UTC
        $this->assertSame('Kochi Airport → Munnar → Thekkady', $booking->route());

        $this->get("/bookings/{$booking->id}")->assertOk()->assertSee('BK/2026-27/0001')->assertSee('Prepare a quote');
    }

    public function test_numbers_are_sequential_per_financial_year(): void
    {
        $customer = $this->inOrganization(fn () => Party::factory()->create());
        $existing = ['party_id' => $customer->id, 'new_customer_name' => '', 'new_customer_phone' => ''];

        $this->post('/bookings', $this->enquiry($existing));
        $this->post('/bookings', $this->enquiry($existing));
        $this->post('/bookings', $this->enquiry([...$existing, 'pickup_at' => '2027-04-02T06:00', 'return_at' => '2027-04-03T20:00']));

        $numbers = $this->inOrganization(fn () => Booking::orderBy('id')->pluck('number')->all());
        $this->assertSame(['BK/2026-27/0001', 'BK/2026-27/0002', 'BK/2027-28/0001'], $numbers);
    }

    public function test_enquiry_mistakes_are_explained(): void
    {
        $this->inOrganization(fn () => Party::factory()->create(['name' => 'Anita', 'phone' => '+919847011111']));

        $this->post('/bookings', $this->enquiry(['return_at' => '2026-12-19T06:00']))->assertSessionHasErrors(['return_at' => 'The return must be after the pickup.']);
        $this->post('/bookings', $this->enquiry())->assertSessionHasErrors(['new_customer_phone' => 'Anita already has this number. Choose them from the customer list.']);
        $this->post('/bookings', $this->enquiry(['new_customer_name' => '', 'new_customer_phone' => '']))->assertSessionHasErrors('party_id');
    }

    public function test_the_quote_builder_uses_the_rate_card_and_saves_versions(): void
    {
        $this->post('/bookings', $this->enquiry());
        $booking = $this->inOrganization(fn () => Booking::sole());
        app(CurrentOrganization::class)->set($this->organization);

        // 3 days, 2 nights from the booking dates; ₹4,000 incl. 100 km, ₹23/km, bata ₹500, night ₹300 from the rate card.
        $builder = Livewire::test(QuoteBuilder::class, ['booking' => $booking])
            ->assertSet('days', '3')->assertSet('nights', '2')->assertSet('base', '4000.00')->assertSet('extraKm', '23.00')
            ->set('estimatedKm', '352');
        $this->assertSame(1189600, $builder->viewData('preview')['total_minor']);   // 4,000 + 5,796 + 1,500 + 600

        $builder->call('save')->assertHasNoErrors()->assertRedirect("/bookings/{$booking->id}");
        $quote = $this->inOrganization(fn () => Quotation::sole());
        $this->assertSame([1, 1189600], [$quote->version, $quote->total_minor]);
        $this->assertSame('quoted', $this->inOrganization(fn () => $booking->fresh()->status->value));

        // A revision is a new version; a sent quote is never edited.
        Livewire::test(QuoteBuilder::class, ['booking' => $booking])->set('base', '3500')->set('discount', '96')->call('save');
        $this->assertSame([1, 2], $this->inOrganization(fn () => Quotation::orderBy('version')->pluck('version')->all()));
        $this->expectException(LogicException::class);
        $this->inOrganization(fn () => $quote->update(['total_minor' => 1]));
    }

    public function test_quote_builder_rejects_bad_amounts(): void
    {
        $this->post('/bookings', $this->enquiry());
        $booking = $this->inOrganization(fn () => Booking::sole());
        app(CurrentOrganization::class)->set($this->organization);

        Livewire::test(QuoteBuilder::class, ['booking' => $booking])
            ->set('base', 'four thousand')->set('estimatedKm', '')->set('nights', '9')->call('save')
            ->assertHasErrors(['base', 'estimatedKm', 'nights']);
        Livewire::test(QuoteBuilder::class, ['booking' => $booking])->set('estimatedKm', '100')->set('discount', '99999')->call('save')
            ->assertHasErrors(['discount']);
        $this->assertSame(0, $this->inOrganization(fn () => Quotation::count()));
    }

    public function test_pdf_confirm_and_cancel(): void
    {
        $booking = $this->inOrganization(fn () => Booking::factory()->create());
        $quote = $this->inOrganization(fn () => Quotation::factory()->create(['booking_id' => $booking->id]));
        $otherQuote = $this->inOrganization(fn () => Quotation::factory()->create());

        $pdf = $this->get("/bookings/{$booking->id}/quotations/{$quote->id}/pdf")->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $this->post("/bookings/{$booking->id}/quotations/{$otherQuote->id}/confirm")->assertNotFound();
        $this->post("/bookings/{$booking->id}/quotations/{$quote->id}/confirm")->assertRedirect();
        $booking = $this->inOrganization(fn () => $booking->fresh());
        $this->assertSame(['confirmed', $quote->id], [$booking->status->value, $booking->accepted_quotation_id]);
        $this->get("/bookings/{$booking->id}/edit")->assertOk();

        $this->post("/bookings/{$booking->id}/cancel", ['cancel_reason' => ''])->assertSessionHasErrors('cancel_reason');
        $this->post("/bookings/{$booking->id}/cancel", ['cancel_reason' => 'Flight cancelled'])->assertRedirect();
        $this->get("/bookings/{$booking->id}")->assertSee('Cancelled: Flight cancelled');
        $this->get("/bookings/{$booking->id}/edit")->assertSessionHasErrors('booking');
    }

    public function test_rate_cards_and_business_profile_need_settings_permission(): void
    {
        $this->post('/settings/rate-cards', ['name' => 'Innova', 'basis' => 'day', 'base' => '3,500', 'included_km' => 250, 'extra_km' => '18', 'is_active' => '1'])
            ->assertRedirect('/settings/rate-cards');
        $card = $this->inOrganization(fn () => RateCard::where('name', 'Innova')->sole());
        $this->assertSame([350000, 1800, 0], [$card->base_minor, $card->extra_km_minor, $card->driver_bata_minor]);

        $this->put('/settings/business', ['name' => 'Wenza Holidays', 'state_code' => '32', 'gstin' => '27AAPFU0939F1ZW'])->assertSessionHasErrors('gstin');
        $this->put('/settings/business', ['name' => 'Wenza Holidays', 'state_code' => '32', 'phone' => '9847000000', 'gst_registered' => '1'])->assertRedirect();
        $organization = $this->organization->fresh();
        $this->assertSame(['Wenza Holidays', '+919847000000', false], [$organization->name, $organization->phone, $organization->gst_registered]);   // no GSTIN, no GST

        $this->actingAs($this->addMember($this->organization, User::factory()->create(), 'Booking Manager'));
        $this->get('/settings/rate-cards')->assertForbidden();
        $this->get('/bookings/create')->assertOk();
    }

    public function test_permissions(): void
    {
        $booking = $this->inOrganization(fn () => Booking::factory()->create());

        $this->actingAs($this->addMember($this->organization, User::factory()->create(), 'Fleet Manager'));
        $this->get("/bookings/{$booking->id}")->assertOk()->assertDontSee('Prepare a quote');
        $this->get('/bookings/create')->assertOk();   // anyone may send an enquiry (EnquiryTest), but not edit one
        $this->get("/bookings/{$booking->id}/edit")->assertForbidden();
        app(CurrentOrganization::class)->set($this->organization);
        Livewire::test(QuoteBuilder::class, ['booking' => $booking])->assertForbidden();

        $this->actingAs($this->addMember($this->organization, User::factory()->create(), 'Driver'));
        $this->get('/bookings')->assertForbidden();
    }

    public function test_a_confirmed_trip_is_edited_but_its_dates_stay_for_change_dates(): void
    {
        $booking = $this->inOrganization(fn () => Booking::factory()->create(['status' => 'confirmed', 'pickup_location' => 'Vattoli', 'drop_location' => null]));
        $pickup = $booking->pickup_at->toIso8601String();

        $this->get("/bookings/{$booking->id}/edit")->assertOk()->assertSee('Change dates')->assertDontSee('name="pickup_at"', false);
        $this->put("/bookings/{$booking->id}", ['party_id' => $booking->party_id, 'pickup_location' => 'Vattoli', 'itinerary' => "Ooty\nCoonoor",
            'pickup_at' => '2030-01-01T10:00', 'passengers' => 6])->assertRedirect("/bookings/{$booking->id}")->assertSessionHas('status', 'Booking updated.');

        $booking = $this->inOrganization(fn () => $booking->fresh()->load('stops'));
        $this->assertSame(['Vattoli → Ooty → Coonoor', 6, $pickup], [$booking->route(), $booking->passengers, $booking->pickup_at->toIso8601String()]);
    }
}
