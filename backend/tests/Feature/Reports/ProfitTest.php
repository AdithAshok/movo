<?php

namespace Tests\Feature\Reports;

use App\Domain\Billing\Billing;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Bookings\Models\Booking;
use App\Domain\Expenses\Expenses;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\Ledger\DriverAccounts;
use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\Models\Account;
use App\Domain\Operations\Models\Duty;
use App\Domain\Operations\Models\OdometerReading;
use App\Domain\People\Models\Driver;
use App\Domain\Reports\Finance;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfitTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private Duty $duty;

    private Vehicle $winger;

    private Vehicle $spare;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Asia/Kolkata')->setDate(2026, 11, 25)->setTime(12, 0));
        $this->owner = $this->signInWithOrganization();
        $this->organization = $this->owner->organizations()->first();

        // November: one 352 km trip on the Winger (₹13,000 fare + ₹180 toll billed, ₹4,200 fuel, ₹180 toll, ₹1,500 trip pay),
        // a ₹900 repair on a second vehicle, and ₹300 of costs not linked to any vehicle.
        $this->inOrganization(function () {
            $bank = Account::factory()->create(['name' => 'SBI current', 'money_kind' => 'bank']);
            Ledger::post('opening', '2026-11-01', 'Opening', [['account' => $bank, 'debit' => 50_000_00], ['account' => 'opening_balance', 'credit' => 50_000_00]]);
            $driver = Driver::factory()->create(['name' => 'Suresh']);
            [$this->winger, $this->spare] = [Vehicle::factory()->create(['registration_no' => 'KL07CD4521']), Vehicle::factory()->create(['registration_no' => 'KL39XY0001'])];
            $booking = Booking::factory()->create(['status' => 'confirmed']);
            $this->duty = Duty::factory()->create(['booking_id' => $booking->id, 'vehicle_id' => $this->winger->id, 'driver_id' => $driver->id,
                'status' => 'completed', 'driver_pay_minor' => 1_500_00, 'actual_end_at' => now()->parse('2026-11-21 19:00', 'Asia/Kolkata')->utc()]);
            $start = OdometerReading::factory()->create(['vehicle_id' => $this->winger->id, 'duty_id' => $this->duty->id, 'reading_km' => 48000]);
            $end = OdometerReading::factory()->create(['vehicle_id' => $this->winger->id, 'duty_id' => $this->duty->id, 'reading_km' => 48352]);
            $this->duty->forceFill(['start_reading_id' => $start->id, 'end_reading_id' => $end->id])->save();
            DriverAccounts::syncPay($this->duty, $this->owner);

            $onDuty = ['spent_on' => '2026-11-20', 'vehicle_id' => $this->winger->id, 'duty_id' => $this->duty->id, 'driver_id' => $driver->id];
            $toll = Expenses::record($onDuty + ['category' => 'toll', 'amount' => '180', 'paid_by' => 'driver'], null, $this->owner, approve: true);
            Expenses::record($onDuty + ['category' => 'fuel', 'amount' => '4200', 'paid_by' => 'office', 'paid_from_account_id' => $bank->id], null, $this->owner, approve: true);
            Expenses::record(['spent_on' => '2026-11-10', 'category' => 'repair', 'amount' => '900', 'paid_by' => 'office', 'paid_from_account_id' => $bank->id, 'vehicle_id' => $this->spare->id], null, $this->owner, approve: true);
            Expenses::record(['spent_on' => '2026-11-12', 'category' => 'other', 'amount' => '300', 'paid_by' => 'office', 'paid_from_account_id' => $bank->id], null, $this->owner, approve: true);
            Billing::issue($booking, '2026-11-22', null, [['label' => 'Package fare', 'detail' => null, 'amount_minor' => 13_000_00]], [$toll->id], null, $this->owner);
        });
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    public function test_profit_by_vehicle_and_by_duty_agree_with_the_books(): void
    {
        $this->inOrganization(function () {
            $this->assertSame(['income' => 13_180_00, 'costs' => 7_080_00, 'profit' => 6_100_00], Finance::summary('2026-11-01', '2026-11-30'));
            $this->assertSame(['income' => 0, 'costs' => 0, 'profit' => 0], Finance::summary('2026-10-01', '2026-10-31'));

            $vehicles = Finance::byVehicle('2026-11-01', '2026-11-30');
            $winger = $vehicles[$this->winger->id];
            $this->assertSame([13_180_00, 5_880_00, 7_300_00, 352, 20_73], [$winger['income'], $winger['costs'], $winger['profit'], $winger['km'], $winger['per_km']]);
            $this->assertSame(-900_00, $vehicles[$this->spare->id]['profit']);
            $this->assertSame(300_00, $vehicles[0]['costs']);   // not linked to a vehicle
            $this->assertSame([$this->winger->id, 0, $this->spare->id], $vehicles->keys()->all());   // most profitable first

            $duties = Finance::byDuty('2026-11-01', '2026-11-30');
            $this->assertSame([7_300_00, 352], [$duties[$this->duty->id]['profit'], $duties[$this->duty->id]['km']]);
            $this->assertSame(1_200_00, $duties[0]['costs']);

            $this->assertSame([
                ['Trip income', 13_000_00], ['Toll, parking and permits recovered', 180_00],
                ['Fuel', 4_200_00], ['Toll and parking', 180_00], ['Driver pay', 1_500_00],
            ], Finance::dutyBreakdown($this->duty)->map(fn ($r) => [$r['account']->name, $r['amount']])->all());

            $this->assertSame(['money' => 50_000_00 - 5_400_00, 'customers_owe' => 13_180_00, 'customer_advances' => 0, 'drivers_owed' => 1_680_00, 'drivers_hold' => 0], Finance::position());

            // A cancelled invoice nets out.
            Billing::cancelInvoice(Invoice::sole(), 'Wrong amount', $this->owner);
            $this->assertSame(0, Finance::summary('2026-11-01', '2026-11-30')['income']);
        });
    }

    public function test_report_pages_dashboard_and_csv(): void
    {
        $this->get('/money/profit')->assertOk()->assertSee('₹6,100.00', false)->assertSee('KL 07 CD 4521')->assertSee('₹20.73', false)->assertSee('Not linked to a vehicle');
        $this->get('/money/profit?view=duty')->assertOk()->assertSee($this->duty->number)->assertSee('₹7,300.00', false);
        $this->get('/money/profit?period=last_month')->assertOk()->assertSee('Nothing in this period');
        $this->get('/money/profit?period=custom&from=2026-11-15&to=2026-11-30')->assertOk()->assertSee('₹7,300.00', false)->assertDontSee('KL 39 XY 0001');   // the ₹900 repair (10 Nov) and ₹300 (12 Nov) drop out

        $csv = $this->get('/money/profit?format=csv&view=duty')->assertOk()->streamedContent();
        $this->assertStringContainsString("{$this->duty->number},2026-", $csv);
        $this->assertStringContainsString('13180.00,5880.00,7300.00', $csv);
        $this->assertStringContainsString('-1200.00', $csv);

        $this->get('/dashboard/figures')->assertOk()->assertSee('Profit this month')->assertSee('₹6,100.00', false)->assertSee('Customers owe')->assertSee('Owed to drivers');
        $this->get("/duties/{$this->duty->id}")->assertOk()->assertSee('Profit on this duty')->assertSee('₹20.73 per km', false);
        $this->get("/vehicles/{$this->winger->id}")->assertOk()->assertSee('This financial year')->assertSee('₹7,300.00', false);
    }

    public function test_only_money_roles_see_profit(): void
    {
        $manager = $this->addMember($this->organization, User::factory()->create(), 'Fleet Manager');

        $this->actingAs($manager)->get('/money/profit')->assertForbidden();
        $this->get('/dashboard/figures')->assertOk()->assertDontSee('Profit this month');
        $this->get("/duties/{$this->duty->id}")->assertOk()->assertDontSee('Profit on this duty');
    }
}
