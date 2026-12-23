<?php

namespace Tests\Feature\Operations;

use App\Domain\Billing\Billing;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Bookings\Models\Booking;
use App\Domain\Bookings\Models\BookingStop;
use App\Domain\Expenses\Expenses;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\Ledger\DriverAccounts;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Ledger\Models\JournalLine;
use App\Domain\Operations\Models\Duty;
use App\Domain\Parties\Models\Partner;
use App\Domain\Parties\Models\PartnerCategory;
use App\Domain\Parties\Partners;
use App\Domain\People\Models\Driver;
use App\Domain\Reports\TripAccount;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The trip sheet and account, settling a trip, correcting a bill, late bills, approvals on the home screen, hotels on a trip. */
class TripAccountTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private Driver $suresh;

    private Account $cash;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(now('Asia/Kolkata')->setDate(2026, 11, 22)->setTime(12, 0));
        $this->owner = $this->signInWithOrganization();
        $this->organization = $this->owner->organizations()->first();
        [$this->suresh, $this->cash] = $this->inOrganization(fn () => [
            Driver::factory()->create(['name' => 'Suresh Kumar', 'licence_expiry' => '2030-01-01']),
            Account::factory()->create(['name' => 'Cash in hand', 'money_kind' => 'cash']),
        ]);
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    /** Munnar trip, ₹1,500 pay, driven 352 km from 20 Nov 06:05 to 21 Nov 19:30. */
    private function completedDuty(): Duty
    {
        $booking = $this->inOrganization(fn () => Booking::factory()->create(['status' => 'confirmed', 'pickup_location' => 'Kochi', 'drop_location' => 'Kochi',
            'pickup_at' => now()->parse('2026-11-20 06:00', 'Asia/Kolkata')->utc(), 'return_at' => now()->parse('2026-11-21 20:00', 'Asia/Kolkata')->utc()]));
        $this->inOrganization(fn () => BookingStop::create(['booking_id' => $booking->id, 'position' => 1, 'place' => 'Munnar, Kerala, India']));
        $vehicle = $this->inOrganization(fn () => Vehicle::factory()->create());
        $this->post("/bookings/{$booking->id}/duties", ['vehicle_id' => $vehicle->id, 'driver_id' => $this->suresh->id,
            'planned_start_at' => '2026-11-20T06:00', 'planned_end_at' => '2026-11-21T20:00', 'driver_pay' => '1500', 'confirm' => '1'])->assertSessionHasNoErrors();
        $duty = $this->inOrganization(fn () => Duty::latest('id')->first());
        $this->post("/duties/{$duty->id}/start", ['reading_km' => 48000, 'read_at' => '2026-11-20T06:05'])->assertSessionHasNoErrors();
        $this->post("/duties/{$duty->id}/end", ['reading_km' => 48352, 'read_at' => '2026-11-21T19:30'])->assertSessionHasNoErrors();

        return $duty;
    }

    private function toll(Duty $duty, string $amount = '180', bool $approve = true): Expense
    {
        return $this->inOrganization(fn () => Expenses::record(['spent_on' => '2026-11-20', 'category' => 'toll', 'amount' => $amount, 'paid_by' => 'driver',
            'vehicle_id' => $duty->vehicle_id, 'duty_id' => $duty->id, 'driver_id' => $this->suresh->id], null, $this->owner, approve: $approve));
    }

    private function account(Duty $duty): array
    {
        return $this->inOrganization(fn () => TripAccount::for($duty->fresh()));
    }

    public function test_the_trip_sheet_shows_times_km_and_what_is_left_to_settle(): void
    {
        $duty = $this->completedDuty();
        $this->toll($duty);
        // The driver collected ₹2,000 from the customer.
        $this->inOrganization(fn () => Billing::receive(['party_id' => $duty->booking->party_id, 'booking_id' => $duty->booking_id, 'received_on' => '2026-11-21', 'amount_minor' => 200000,
            'method' => 'cash', 'account_id' => null, 'collected_by_driver_id' => $this->suresh->id, 'reference' => null, 'notes' => null], $this->owner));

        $driver = $this->account($duty)['driver'];
        $this->assertSame([150000, 18000, 200000, 0, 32000], [$driver['pay'], $driver['bills'], $driver['collected'], $driver['paid'], $driver['balance']]);

        $this->get("/duties/{$duty->id}")->assertOk()
            ->assertSeeInOrder(['Trip sheet', 'Started', 'Fri 20 Nov', '06:05', 'Ended', 'Sat 21 Nov', '19:30', 'Took', '37 h 25 m', '2 days', 'Distance', '352 km'], false)
            ->assertSeeInOrder(['Trip account', 'Customer', 'Received', '₹2,000.00', 'Driver', 'Trip pay', '+₹1,500.00', 'Bills the driver paid', '+₹180.00',
                'Customer money the driver collected', '−₹2,000.00', 'Driver to hand over', '₹320.00'], false)
            ->assertSee('Settle this trip with Suresh')
            ->assertSee(rawurlencode('352 km'), false)->assertSee('Send trip summary');

        // Settle from the trip: the money counts in this trip's account, and in his account.
        $this->post("/money/drivers/{$this->suresh->id}/move", ['token' => (string) Str::uuid(), 'direction' => 'receive', 'amount' => '320',
            'account_id' => $this->cash->id, 'moved_on' => '2026-11-22', 'duty_id' => $duty->id])->assertRedirect("/duties/{$duty->id}")->assertSessionHasNoErrors();
        $this->assertSame([-32000, 0], [$this->account($duty)['driver']['paid'], $this->account($duty)['driver']['balance']]);
        $this->assertSame(0, $this->inOrganization(fn () => DriverAccounts::balance($this->suresh)));
        $this->get("/duties/{$duty->id}")->assertSee('Handed over by the driver')->assertSeeInOrder(['Settled', '₹0.00'], false);

        // Another driver's trip cannot take his money.
        $other = $this->inOrganization(fn () => Duty::factory()->create());
        $this->post("/money/drivers/{$this->suresh->id}/move", ['token' => (string) Str::uuid(), 'direction' => 'pay', 'amount' => '100',
            'account_id' => $this->cash->id, 'moved_on' => '2026-11-22', 'duty_id' => $other->id])->assertSessionHasErrors('duty_id');
    }

    public function test_the_trips_page_lists_completed_trips_with_what_the_driver_is_owed(): void
    {
        $duty = $this->completedDuty();
        $this->toll($duty, '250', approve: false);

        $this->get('/trips')->assertOk()->assertSee($duty->booking->route())->assertSee('352 km')
            ->assertSee('Give driver ₹1,500.00', false)->assertSee('1 to approve')->assertSee('Bills ₹250.00', false);
        $this->get('/trips?show=running')->assertOk()->assertSee('No running trips');
        $this->get('/trips?q=nowhere')->assertOk()->assertSee('No trips match');
        $this->get('/bookings')->assertSee('/trips', false);
        // The booking shows when it really ran.
        $this->get("/bookings/{$duty->booking_id}")->assertSee('Started Fri 20 Nov, 06:05')->assertSee('Trip sheet, bills and driver account');
    }

    public function test_the_office_corrects_an_approved_bill_and_the_books_follow(): void
    {
        $duty = $this->completedDuty();
        $toll = $this->toll($duty);

        $form = ['category' => 'toll', 'amount' => '210', 'spent_on' => '2026-11-20', 'paid_by' => 'driver', 'description' => 'Walayar'];
        $this->put("/expenses/{$toll->id}", $form)->assertRedirect()->assertSessionHasNoErrors();
        $this->put("/expenses/{$toll->id}", $form)->assertSessionHasNoErrors();   // unchanged: nothing re-booked

        $this->assertSame(21000, $this->account($duty)['driver']['bills']);
        $this->assertSame(-171000, $this->inOrganization(fn () => DriverAccounts::balance($this->suresh)));
        $this->assertSame(1, $this->inOrganization(fn () => JournalEntry::where('source_type', 'expense')->whereNotNull('reversal_of_id')->count()));
        $this->get("/expenses/{$toll->id}")->assertOk()->assertSee('₹210.00', false)->assertSee('Change this expense');

        // A charge already on an invoice is changed by cancelling the invoice first.
        $this->inOrganization(fn () => $toll->forceFill(['invoice_id' => Invoice::factory()->create()->id])->save());
        $this->put("/expenses/{$toll->id}", ['amount' => '999'] + $form)->assertSessionHasErrors('expense');
    }

    public function test_the_driver_adds_a_forgotten_bill_after_the_trip_and_the_office_approves_it_from_home(): void
    {
        $duty = $this->completedDuty();
        $driverUser = $this->addMember($this->organization, User::factory()->create(), 'Driver');
        $this->inOrganization(fn () => $this->suresh->forceFill(['user_id' => $driverUser->id])->save());

        $this->actingAs($driverUser)->get("/my/duties/{$duty->id}")->assertOk()
            ->assertSee('Trip done · 352 km')->assertSee('The office owes you')->assertSee('Forgot a bill? Add it');
        $this->get('/my/expenses')->assertSee('Forgot a bill?')->assertSee("/my/duties/{$duty->id}?add=expense", false);

        $bill = ['category' => 'parking', 'amount' => '60', 'paid_by' => 'driver', 'description' => 'Munnar parking'];
        $this->post("/my/duties/{$duty->id}/expenses", $bill)->assertSessionHasErrors('spent_on');
        $this->post("/my/duties/{$duty->id}/expenses", $bill + ['spent_on' => '2026-11-19'])->assertSessionHasErrors('spent_on');   // before the trip
        $this->post("/my/duties/{$duty->id}/expenses", $bill + ['spent_on' => '2026-11-21'])->assertSessionHasNoErrors();
        $expense = $this->inOrganization(fn () => Expense::sole());
        $this->assertSame(['submitted', '2026-11-21'], [$expense->status->value, $expense->spent_on->toDateString()]);

        // The owner sees it first thing on the home screen, marked late, and approves it there.
        $this->actingAs($this->owner)->get('/')->assertOk()->assertSeeInOrder(['Needs your approval', 'Parking', '₹60.00', 'Added after the trip', 'Approve'], false);
        $this->post("/expenses/{$expense->id}/approve")->assertSessionHasNoErrors();
        $this->get('/')->assertSee('Nothing is waiting for you');
        $this->assertSame(6000, $this->account($duty)['driver']['bills']);

        // Two weeks after the trip it goes through the office.
        $this->travel(15)->days();
        $this->actingAs($driverUser)->post("/my/duties/{$duty->id}/expenses", $bill + ['spent_on' => '2026-11-21'])->assertSessionHasErrors('duty');
        $this->get("/my/duties/{$duty->id}")->assertSee('goes through the office');
    }

    public function test_the_driver_sends_a_bill_that_is_not_for_a_trip_and_it_reaches_the_books(): void
    {
        $driverUser = $this->addMember($this->organization, User::factory()->create(), 'Driver');
        $this->inOrganization(fn () => $this->suresh->forceFill(['user_id' => $driverUser->id])->save());
        $vehicle = $this->inOrganization(fn () => Vehicle::factory()->create());

        $this->actingAs($driverUser)->get('/my/expenses')->assertOk()->assertSee('Add a bill (diesel, toll, wash, repair…)')->assertSee('Which vehicle?');
        $bill = ['category' => 'fuel', 'amount' => '3500', 'litres' => '38.5', 'paid_by' => 'driver', 'vehicle_id' => $vehicle->id, 'description' => 'Diesel at Angamaly'];
        $this->post('/my/expenses', $bill)->assertSessionHasErrors('spent_on');
        $this->post('/my/expenses', $bill + ['spent_on' => '2026-11-23'])->assertSessionHasErrors('spent_on');   // tomorrow
        $this->post('/my/expenses', $bill + ['spent_on' => '2026-11-07'])->assertSessionHasErrors('spent_on');   // over 14 days ago
        $this->post('/my/expenses', $bill + ['spent_on' => '2026-11-21'])->assertRedirect('/my/expenses')->assertSessionHasNoErrors();
        $this->get('/my/expenses')->assertSee('Bill sent to the office for approval.')->assertSeeInOrder(['Fuel', '₹3,500.00', 'Awaiting approval', 'No trip'], false);

        $expense = $this->inOrganization(fn () => Expense::sole());
        $this->assertSame([null, $vehicle->id, $this->suresh->id, 'submitted'], [$expense->duty_id, $expense->vehicle_id, $expense->driver_id, $expense->status->value]);

        // Approved, it is a fuel cost of that vehicle and money the office owes the driver.
        $this->actingAs($this->owner)->post("/expenses/{$expense->id}/approve")->assertSessionHasNoErrors();
        $this->inOrganization(function () use ($vehicle) {
            $this->assertSame(-350000, DriverAccounts::balance($this->suresh));
            $this->assertSame(350000, (int) JournalLine::where('vehicle_id', $vehicle->id)->sum('debit_minor'));
        });
    }

    public function test_partner_categories_come_pre_filled_and_the_business_adds_its_own(): void
    {
        $this->get('/partners/categories')->assertOk()
            ->assertSeeInOrder(['Stays', 'Homestay', 'Houseboat', 'Resort', 'Food', 'Highway meal stop', 'Things to do', 'Ayurveda centre / spa', 'For the vehicle', 'Fuel station']);
        $this->get('/partners/create')->assertSee('Serviced villa')->assertSee('Mechanic / workshop');

        $this->post('/partners/categories', ['name' => 'Glamping', 'group' => 'stay'])->assertSessionHasNoErrors();
        $this->post('/partners/categories', ['name' => 'glamping', 'group' => 'food'])->assertSessionHasErrors('name');
        $this->post('/partners', ['type' => 'glamping', 'name' => 'Vagamon Hills Camp', 'place' => 'Vagamon'])->assertSessionHasNoErrors();
        $this->post('/partners', ['type' => 'houseboat', 'name' => 'Lake Queen', 'place' => 'Alappuzha'])->assertSessionHasNoErrors();
        $this->post('/partners', ['type' => 'workshop', 'name' => 'Highway Motors', 'place' => 'Angamaly'])->assertSessionHasNoErrors();
        $this->post('/partners', ['type' => 'spaceship', 'name' => 'Nowhere', 'place' => 'Kochi'])->assertSessionHasErrors('type');

        $this->get('/partners?group=stay')->assertSee('Vagamon Hills Camp')->assertSee('Lake Queen')->assertDontSee('Highway Motors');
        $this->get('/partners?type=glamping')->assertSee('Glamping · Vagamon')->assertDontSee('Lake Queen');

        // Hidden from new places; the camp keeps it.
        $glamping = $this->inOrganization(fn () => PartnerCategory::where('key', 'glamping')->sole());
        $this->put("/partners/categories/{$glamping->id}", ['name' => 'Glamping tents', 'group' => 'stay', 'archived' => '1'])->assertSessionHasNoErrors();
        $this->get('/partners/create')->assertDontSee('Glamping tents');
        $camp = $this->inOrganization(fn () => Partner::where('name', 'Vagamon Hills Camp')->sole());
        $this->get("/partners/{$camp->id}/edit")->assertSee('Glamping tents');
        $this->get('/partners?q=Vagamon')->assertSee('Glamping tents · Vagamon');
    }

    public function test_hotels_and_restaurants_show_on_trips_through_their_town(): void
    {
        $duty = $this->completedDuty();
        $this->post('/partners', ['type' => 'hotel', 'name' => 'Tea County', 'place' => 'Munnar', 'phone' => '9847012345', 'has_tie_up' => '1', 'tie_up' => 'Deluxe ₹2,800; driver room free'])
            ->assertSessionHasNoErrors();
        $this->post('/partners', ['type' => 'restaurant', 'name' => 'Saravana Bhavan', 'place' => 'Thrissur'])->assertSessionHasNoErrors();
        $this->post('/partners', ['type' => 'hotel', 'name' => 'No town'])->assertSessionHasErrors('place');

        $this->get('/partners')->assertOk()->assertSeeInOrder(['Munnar', 'Tea County', 'Tie-up', 'Deluxe ₹2,800', 'Thrissur', 'Saravana Bhavan'], false)->assertSee('wa.me/919847012345', false);
        $this->get('/partners?q=munnar')->assertSee('Tea County')->assertDontSee('Saravana Bhavan');
        $this->get('/partners?type=restaurant')->assertSee('Saravana Bhavan')->assertDontSee('Tea County');
        $this->get("/bookings/{$duty->booking_id}")->assertSee('Our hotels and restaurants on this trip')->assertSee('Tea County')->assertDontSee('Saravana Bhavan');

        // Near a planned road: only those within 5 km, in the order the road reaches them.
        $found = $this->inOrganization(function () {
            Partner::where('name', 'Tea County')->update(['latitude' => 10.0889, 'longitude' => 77.0595]);
            Partner::where('name', 'Saravana Bhavan')->update(['latitude' => 10.5276, 'longitude' => 76.2144]);
            $road = array_map(fn ($i) => [9.9312 + $i * 0.0016, 76.2673 + $i * 0.0079], range(0, 100));   // Kochi towards Munnar

            return Partners::nearRoute($road);
        });
        $this->assertSame(['Tea County'], $found->pluck('name')->all());
    }

    public function test_history_and_dashboard_figures_load_on_their_own(): void
    {
        $duty = $this->completedDuty();

        $this->get("/history/duty/{$duty->id}")->assertOk()->assertSee('created');
        $this->get("/history/user/{$this->owner->id}")->assertNotFound();
        $this->get('/history/duty/999999')->assertNotFound();
        $this->get('/')->assertSee('/dashboard/figures', false)->assertDontSee('Vehicles available');
        $this->get('/dashboard/figures')->assertOk()->assertSee('Vehicles available')->assertDontSee('<html', false);
    }
}
