<?php

namespace Tests\Feature\Ledger;

use App\Domain\Billing\Billing;
use App\Domain\Bookings\Models\Booking;
use App\Domain\Expenses\Expenses;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\Ledger\DriverAccounts;
use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Operations\Models\Duty;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class DriverSettlementTest extends TestCase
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
            Driver::factory()->create(['name' => 'Suresh', 'licence_expiry' => '2030-01-01']),
            Account::factory()->create(['name' => 'Cash in hand', 'money_kind' => 'cash']),
        ]);
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    private function balance(): int
    {
        return $this->inOrganization(fn () => DriverAccounts::balance($this->suresh));
    }

    /** A confirmed booking assigned to Suresh with trip pay, then driven 352 km from the office. */
    private function completedDuty(string $pay = '1500'): Duty
    {
        $booking = $this->inOrganization(fn () => Booking::factory()->create(['status' => 'confirmed',
            'pickup_at' => now()->parse('2026-11-20 06:00', 'Asia/Kolkata')->utc(), 'return_at' => now()->parse('2026-11-21 20:00', 'Asia/Kolkata')->utc()]));
        $vehicle = $this->inOrganization(fn () => Vehicle::factory()->create());
        $this->post("/bookings/{$booking->id}/duties", ['vehicle_id' => $vehicle->id, 'driver_id' => $this->suresh->id,
            'planned_start_at' => '2026-11-20T06:00', 'planned_end_at' => '2026-11-21T20:00', 'driver_pay' => $pay, 'confirm' => '1'])->assertSessionHasNoErrors();
        $duty = $this->inOrganization(fn () => Duty::latest('id')->first());
        $this->post("/duties/{$duty->id}/start", ['reading_km' => 48000, 'read_at' => '2026-11-20T06:05'])->assertSessionHasNoErrors();
        $this->post("/duties/{$duty->id}/end", ['reading_km' => 48352, 'read_at' => '2026-11-21T19:30'])->assertSessionHasNoErrors();

        return $duty;
    }

    public function test_trip_pay_is_owed_on_completion_and_follows_changes(): void
    {
        $duty = $this->completedDuty('1,500');

        $this->assertSame(150000, $this->inOrganization(fn () => $duty->fresh()->driver_pay_minor));
        $this->assertSame(-150000, $this->balance());
        $this->assertSame(150000, $this->inOrganization(fn () => Ledger::balance(Ledger::account('driver_pay'))));
        $this->assertSame('2026-11-21', $this->inOrganization(fn () => JournalEntry::where('idempotency_key', "driver_pay:{$duty->id}:1")->value('entry_date')->toDateString()));

        // Changed after completion: the old amount is reversed, the new one posted.
        $this->post("/duties/{$duty->id}/pay", ['driver_pay' => '1800'])->assertSessionHasNoErrors();
        $this->post("/duties/{$duty->id}/pay", ['driver_pay' => '1800'])->assertSessionHasNoErrors();   // unchanged: nothing posted
        $this->assertSame(-180000, $this->balance());
        $this->assertSame(3, $this->inOrganization(fn () => JournalEntry::where('source_type', 'duty')->count()));
        $this->post("/duties/{$duty->id}/pay", ['driver_pay' => ''])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->balance());
        $this->post("/duties/{$duty->id}/pay", ['driver_pay' => 'lots'])->assertSessionHasErrors('driver_pay');

        $this->get("/duties/{$duty->id}")->assertOk()->assertSee('Not set');
    }

    public function test_pay_on_an_unfinished_duty_waits_for_completion(): void
    {
        $duty = $this->inOrganization(fn () => Duty::factory()->create(['driver_id' => $this->suresh->id]));

        $this->post("/duties/{$duty->id}/pay", ['driver_pay' => '1200'])->assertSessionHasNoErrors();

        $this->assertSame(120000, $this->inOrganization(fn () => $duty->fresh()->driver_pay_minor));
        $this->assertSame(0, $this->balance());
    }

    public function test_statement_and_settling_up_with_the_driver(): void
    {
        $duty = $this->completedDuty();   // owed ₹1,500 pay
        $this->inOrganization(function () use ($duty) {
            // He paid a ₹180 toll himself and collected ₹8,000 from the customer.
            Expenses::record(['spent_on' => '2026-11-20', 'category' => 'toll', 'amount' => '180', 'paid_by' => 'driver',
                'vehicle_id' => $duty->vehicle_id, 'duty_id' => $duty->id, 'driver_id' => $this->suresh->id], null, $this->owner, approve: true);
            Billing::receive(['party_id' => $duty->booking->party_id, 'booking_id' => $duty->booking_id, 'received_on' => '2026-11-21', 'amount_minor' => 800000,
                'method' => 'cash', 'account_id' => null, 'collected_by_driver_id' => $this->suresh->id, 'reference' => null, 'notes' => null], $this->owner);
        });
        $this->assertSame(800000 - 18000 - 150000, $this->balance());   // holds ₹6,320 of office money

        $this->get('/money/drivers')->assertOk()->assertSee('Driver holds office money')->assertSee('₹6,320.00', false);
        $this->get("/money/drivers/{$this->suresh->id}")->assertOk()
            ->assertSee('Trip pay')->assertSee('Toll')->assertSee('Receipt RC/2026-27/0001')->assertSee('value="6320.00"', false);

        // He hands over the cash: settled. A double submit records once.
        $form = ['token' => (string) Str::uuid(), 'direction' => 'receive', 'amount' => '6320', 'account_id' => $this->cash->id, 'moved_on' => '2026-11-22', 'note' => 'Trip settlement'];
        $this->post("/money/drivers/{$this->suresh->id}/move", $form)->assertRedirect()->assertSessionHasNoErrors();
        $this->post("/money/drivers/{$this->suresh->id}/move", $form)->assertRedirect();
        $this->assertSame(0, $this->balance());
        $this->assertSame(632000, $this->inOrganization(fn () => Ledger::balance($this->cash)));

        // Undo a mistaken handover; trip pay can only be changed on the duty.
        $handover = $this->inOrganization(fn () => JournalEntry::where('idempotency_key', "driver:{$form['token']}")->sole());
        $tripPay = $this->inOrganization(fn () => JournalEntry::where('idempotency_key', 'like', 'driver_pay:%')->sole());
        $this->post("/money/drivers/{$this->suresh->id}/entries/{$tripPay->id}/undo")->assertNotFound();
        $this->post("/money/drivers/{$this->suresh->id}/entries/{$handover->id}/undo")->assertRedirect();
        $this->assertSame(632000, $this->balance());

        // An advance before the next trip is money paid to the driver.
        $this->post("/money/drivers/{$this->suresh->id}/move", ['token' => (string) Str::uuid(), 'direction' => 'pay', 'amount' => '1000', 'account_id' => $this->cash->id, 'moved_on' => '2026-11-22'])->assertSessionHasNoErrors();
        $this->assertSame(732000, $this->balance());
        $this->post("/money/drivers/{$this->suresh->id}/move", ['token' => (string) Str::uuid(), 'direction' => 'pay', 'amount' => '0', 'account_id' => $this->cash->id, 'moved_on' => '2026-11-22'])->assertSessionHasErrors('amount');
        $this->get('/money/trial-balance')->assertDontSee('should never happen');
    }

    public function test_the_driver_sees_their_own_account_and_others_cannot_settle(): void
    {
        $this->completedDuty();
        $driverUser = $this->addMember($this->organization, User::factory()->create(), 'Driver');
        $this->inOrganization(fn () => $this->suresh->forceFill(['user_id' => $driverUser->id])->save());

        $this->actingAs($driverUser)->get('/my/duties')->assertOk()->assertSee('The office owes you')->assertSee('₹1,500.00', false)->assertSee('Trip pay');
        $this->get("/money/drivers/{$this->suresh->id}")->assertForbidden();

        $manager = $this->addMember($this->organization, User::factory()->create(), 'Fleet Manager');
        $this->actingAs($manager)->get('/money/drivers')->assertForbidden();
        $this->get("/drivers/{$this->suresh->id}")->assertOk()->assertDontSee('money/drivers');
    }
}
