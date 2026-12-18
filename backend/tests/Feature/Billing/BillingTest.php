<?php

namespace Tests\Feature\Billing;

use App\Domain\Billing\Billing;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\Receipt;
use App\Domain\Bookings\Models\Booking;
use App\Domain\Bookings\Models\Quotation;
use App\Domain\Expenses\Expenses;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Identity\Models\User;
use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\Models\Account;
use App\Domain\Operations\Models\Duty;
use App\Domain\Operations\Models\OdometerReading;
use App\Domain\Parties\Models\Party;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private Booking $booking;

    private Account $bank;

    private Driver $suresh;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Asia/Kolkata')->setDate(2026, 11, 22)->setTime(12, 0));
        $this->owner = $this->signInWithOrganization();
        $this->organization = $this->owner->organizations()->first();

        // Wenza's tariff: ₹4,000 incl. 100 km, ₹23/km beyond; bata ₹500/day, night halt ₹300, permit estimate ₹1,500.
        [$this->booking, $this->bank, $this->suresh] = $this->inOrganization(function () {
            $booking = Booking::factory()->create(['status' => 'confirmed', 'party_id' => Party::factory()->create(['name' => 'Ravi Menon', 'phone' => '+919847011111'])->id]);
            $quote = Quotation::factory()->create(['booking_id' => $booking->id, 'estimated_km' => 300, 'days' => 3, 'nights' => 2,
                'driver_bata_minor' => 50000, 'night_halt_minor' => 30000, 'permit_minor' => 150000, 'total_minor' => 1300000]);
            $booking->forceFill(['accepted_quotation_id' => $quote->id])->save();
            $suresh = Driver::factory()->create(['name' => 'Suresh']);
            $duty = Duty::factory()->create(['booking_id' => $booking->id, 'driver_id' => $suresh->id, 'status' => 'completed']);
            $start = OdometerReading::factory()->create(['vehicle_id' => $duty->vehicle_id, 'duty_id' => $duty->id, 'reading_km' => 48000]);
            $end = OdometerReading::factory()->create(['vehicle_id' => $duty->vehicle_id, 'duty_id' => $duty->id, 'reading_km' => 48352]);
            $duty->forceFill(['start_reading_id' => $start->id, 'end_reading_id' => $end->id])->save();
            $base = ['spent_on' => '2026-11-20', 'vehicle_id' => $duty->vehicle_id, 'duty_id' => $duty->id, 'driver_id' => $suresh->id, 'paid_by' => 'driver'];
            Expenses::record($base + ['category' => 'toll', 'amount' => '180', 'description' => 'Walayar'], null, $this->owner, approve: true);
            Expenses::record($base + ['category' => 'fuel', 'amount' => '4200'], null, $this->owner, approve: true);   // not billable

            return [$booking, Account::factory()->create(['name' => 'SBI current']), $suresh];
        });
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    /** @return array<string, mixed> */
    private function invoiceForm(array $overrides = []): array
    {
        $draft = $this->inOrganization(fn () => Billing::draft($this->booking->fresh()));

        return array_merge([
            'invoice_date' => '2026-11-22',
            'lines' => array_map(fn ($l) => ['label' => $l['label'], 'detail' => $l['detail'], 'amount' => (string) ($l['amount_minor'] / 100)], $draft['trip']),
            'expenses' => $draft['charges']->pluck('id')->all(),
        ], $overrides);
    }

    private function balance(string|Account $account): int
    {
        return $this->inOrganization(fn () => Ledger::balance(is_string($account) ? Ledger::account($account) : $account));
    }

    public function test_the_draft_reprices_the_tariff_with_the_km_driven_and_adds_charges_at_actuals(): void
    {
        $draft = $this->inOrganization(fn () => Billing::draft($this->booking->fresh()));

        $this->assertSame(352, $draft['actual_km']);
        $this->assertSame([
            ['Package fare', 400000], ['Extra km', 579600], ['Driver bata', 150000], ['Night halt', 60000], ['Interstate permit / border tax', 150000],
        ], array_map(fn ($l) => [$l['label'], $l['amount_minor']], $draft['trip']));
        $this->assertSame(['Walayar'], $draft['charges']->pluck('description')->all());

        $this->get("/bookings/{$this->booking->id}/invoices/create")->assertOk()
            ->assertSee('352 km')->assertSee('252 km × ₹23.00', false)->assertSee('Walayar');
    }

    public function test_advance_invoice_and_driver_collected_balance_reach_the_books(): void
    {
        $receipt = ['party_id' => $this->booking->party_id, 'booking_id' => $this->booking->id, 'received_on' => '2026-11-15', 'method' => 'upi'];

        // Advance before the trip, into the bank.
        $this->post('/receipts', $receipt + ['amount' => '5000', 'into' => "account:{$this->bank->id}"])->assertRedirect()->assertSessionHasNoErrors();
        $party = $this->booking->customer;
        $this->assertSame(-500000, $this->inOrganization(fn () => Billing::customerBalance($party)));

        // Invoice: trip lines with a ₹396 discount, plus the toll at actuals.
        $form = $this->invoiceForm();
        $form['lines'][] = ['label' => 'Discount', 'detail' => '', 'amount' => '-396'];
        $this->post("/bookings/{$this->booking->id}/invoices", $form)->assertRedirect()->assertSessionHasNoErrors();
        $invoice = $this->inOrganization(fn () => Invoice::sole());
        $this->assertSame(['INV/2026-27/0001', 1318000], [$invoice->number, $invoice->total_minor]);
        $this->assertSame(1300000, $this->balance('trip_income'));
        $this->assertSame(18000, $this->balance('charges_recovered'));
        $this->assertSame(818000, $this->inOrganization(fn () => Billing::customerBalance($party)));
        $this->assertSame($invoice->id, $this->inOrganization(fn () => Expense::where('description', 'Walayar')->value('invoice_id')));
        $this->assertTrue($this->inOrganization(fn () => Billing::draft($this->booking->fresh())['charges']->isEmpty()));   // never billed twice

        // The driver collects the balance in cash: the customer is settled, the driver now holds it.
        $this->post('/receipts', $receipt + ['received_on' => '2026-11-22', 'method' => 'cash', 'amount' => '8180', 'into' => "driver:{$this->suresh->id}"])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->inOrganization(fn () => Billing::customerBalance($party)));
        $this->assertSame(818000 - 18000 - 420000, $this->balance('drivers'));   // holds ₹8,180; is owed the ₹180 toll and ₹4,200 fuel he paid
        $this->assertSame(500000, $this->balance($this->bank));

        $this->get("/bookings/{$this->booking->id}")->assertOk()->assertSee('INV/2026-27/0001')->assertSee('With Suresh (driver)')->assertSee('Balance due');
        $this->get("/invoices/{$invoice->id}")->assertOk()->assertSee('₹13,180.00', false)->assertSee('wa.me/919847011111', false);
        $this->get("/invoices/{$invoice->id}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get("/parties/{$party->id}")->assertOk()->assertSee('Settled');
        $this->get('/money/trial-balance')->assertOk()->assertDontSee('should never happen');
    }

    public function test_cancelling_reverses_the_books_and_frees_the_charges(): void
    {
        $this->post("/bookings/{$this->booking->id}/invoices", $this->invoiceForm())->assertSessionHasNoErrors();
        $this->post('/receipts', ['party_id' => $this->booking->party_id, 'booking_id' => $this->booking->id, 'received_on' => '2026-11-22',
            'method' => 'upi', 'amount' => '1000', 'into' => "account:{$this->bank->id}"]);
        [$invoice, $receipt] = $this->inOrganization(fn () => [Invoice::sole(), Receipt::sole()]);

        $this->post("/invoices/{$invoice->id}/cancel")->assertSessionHasErrors('cancel_reason');
        $this->post("/invoices/{$invoice->id}/cancel", ['cancel_reason' => 'Wrong km'])->assertSessionHasNoErrors();
        $this->post("/invoices/{$invoice->id}/cancel", ['cancel_reason' => 'Again'])->assertSessionHasErrors('invoice');
        $this->post("/receipts/{$receipt->id}/cancel", ['cancel_reason' => 'Entered twice'])->assertSessionHasNoErrors();

        $this->assertSame([0, 0, 0, 0], [$this->balance('trip_income'), $this->balance('charges_recovered'), $this->balance('receivables'), $this->balance($this->bank)]);
        $this->assertNull($this->inOrganization(fn () => Expense::where('description', 'Walayar')->value('invoice_id')));
        $this->get("/invoices/{$invoice->id}")->assertSee('Cancelled: Wrong km');
        $this->get("/invoices/{$invoice->id}/pdf")->assertOk();

        // A new invoice takes the next number; the cancelled one keeps its own.
        $this->post("/bookings/{$this->booking->id}/invoices", $this->invoiceForm())->assertSessionHasNoErrors();
        $this->assertSame(['INV/2026-27/0001', 'INV/2026-27/0002'], $this->inOrganization(fn () => Invoice::orderBy('id')->pluck('number')->all()));
    }

    public function test_invalid_invoices_and_receipts_are_refused(): void
    {
        $enquiry = $this->inOrganization(fn () => Booking::factory()->create(['party_id' => $this->booking->party_id]));
        $this->get("/bookings/{$enquiry->id}/invoices/create")->assertSessionHasErrors('booking');

        $this->post("/bookings/{$this->booking->id}/invoices", $this->invoiceForm(['invoice_date' => '2026-11-23']))->assertSessionHasErrors('invoice_date');
        $this->post("/bookings/{$this->booking->id}/invoices", $this->invoiceForm(['lines' => [['label' => 'Fare', 'amount' => 'abc']]]))->assertSessionHasErrors('lines.0.amount');
        $this->post("/bookings/{$this->booking->id}/invoices", $this->invoiceForm(['lines' => [], 'expenses' => []]))->assertSessionHasErrors('lines');
        $this->post("/bookings/{$this->booking->id}/invoices", $this->invoiceForm(['lines' => [['label' => 'Fare', 'amount' => '100'], ['label' => 'Discount', 'amount' => '-200']]]))
            ->assertSessionHasErrors('lines');

        $other = $this->inOrganization(fn () => Party::factory()->create());
        $receipt = ['received_on' => '2026-11-22', 'method' => 'upi', 'amount' => '100', 'into' => "account:{$this->bank->id}"];
        $this->post('/receipts', $receipt + ['party_id' => $other->id, 'booking_id' => $this->booking->id])->assertSessionHasErrors('booking_id');
        $this->post('/receipts', ['into' => 'account:999999', 'party_id' => $other->id] + $receipt)->assertSessionHasErrors('into');
        $this->assertSame(0, $this->inOrganization(fn () => Invoice::count() + Receipt::count()));
    }

    public function test_permissions(): void
    {
        $manager = $this->addMember($this->organization, User::factory()->create(), 'Fleet Manager');
        $bookings = $this->addMember($this->organization, User::factory()->create(), 'Booking Manager');

        $this->actingAs($manager)->get('/invoices')->assertForbidden();
        $this->get("/bookings/{$this->booking->id}")->assertOk()->assertDontSee('Record advance');
        $this->actingAs($bookings)->get('/invoices')->assertOk();
        $this->get('/receipts')->assertOk();
        $this->post("/bookings/{$this->booking->id}/invoices", $this->invoiceForm())->assertSessionHasNoErrors();
    }
}
