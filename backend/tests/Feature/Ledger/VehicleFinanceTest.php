<?php

namespace Tests\Feature\Ledger;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Ledger\VehicleFinance;
use App\Domain\Reports\Statements;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class VehicleFinanceTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Vehicle $winger;

    private Account $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Asia/Kolkata')->setDate(2026, 11, 22)->setTime(12, 0));
        $this->organization = $this->signInWithOrganization()->organizations()->first();
        $this->put('/money/books-start', ['books_start_on' => '2026-04-01'])->assertSessionHasNoErrors();
        $this->inOrganization(function () {
            $this->winger = Vehicle::factory()->create(['purchase_date' => null, 'purchase_price_minor' => null]);
            $this->bank = Account::create(['code' => '1000', 'name' => 'SBI current', 'type' => 'asset', 'money_kind' => 'bank']);
        });
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    public function test_a_vehicle_bought_before_the_books_start_opens_with_its_value_and_loan_then_pays_emis(): void
    {
        $this->get("/vehicles/{$this->winger->id}")->assertSee('Put in the books');
        $this->post("/money/vehicles/{$this->winger->id}/books", ['bought_on' => '2024-06-01', 'value' => '12,00,000', 'loan' => '7,00,000',
            'loan_lender' => 'Tata Motors Finance', 'loan_rate' => '9.5', 'loan_emi' => '25000', 'depreciation_rate' => '30'])->assertSessionHasNoErrors();

        $opening = $this->inOrganization(fn () => JournalEntry::where('idempotency_key', "vehicle-asset:{$this->winger->id}")->sole());
        $this->assertSame('2026-04-01', $opening->entry_date->toDateString());
        $this->assertSame([120000000, 70000000], $this->inOrganization(fn () => [VehicleFinance::bookValue($this->winger), VehicleFinance::loanOwed($this->winger)]));
        $this->assertSame(50000000, $this->inOrganization(fn () => Ledger::balance(Ledger::account('opening_balance'))));
        $this->post("/money/vehicles/{$this->winger->id}/books", ['bought_on' => '2024-06-01', 'value' => '1', 'depreciation_rate' => '30'])->assertStatus(409);

        // A month's interest on ₹7,00,000 at 9.5%: ₹5,541.67.
        $this->assertSame(554167, $this->inOrganization(fn () => VehicleFinance::suggestedInterest($this->winger->fresh())));
        $this->get("/vehicles/{$this->winger->id}")->assertSee('Pay EMI')->assertSee('value="5541.67"', false)->assertSee('Tata Motors Finance');
        $emi = ['token' => (string) Str::uuid(), 'paid_on' => '2026-05-05', 'amount' => '25000', 'interest' => '5541.67', 'paid_from' => $this->bank->id];
        $this->post("/money/vehicles/{$this->winger->id}/emi", $emi)->assertSessionHasNoErrors();
        $this->post("/money/vehicles/{$this->winger->id}/emi", $emi);   // double submit
        $this->assertSame(70000000 - 1945833, $this->inOrganization(fn () => VehicleFinance::loanOwed($this->winger)));
        $this->assertSame([554167, -2500000], $this->inOrganization(fn () => [Ledger::balance(Ledger::account('loan_interest')), Ledger::balance($this->bank)]));

        $this->post("/money/vehicles/{$this->winger->id}/emi", [...$emi, 'token' => (string) Str::uuid(), 'interest' => '30000'])->assertSessionHasErrors('interest');
        $this->post("/money/vehicles/{$this->winger->id}/emi", [...$emi, 'token' => (string) Str::uuid(), 'amount' => '9,00,000', 'interest' => '0'])->assertSessionHasErrors('amount');

        // Interest counts in the vehicle's profit; the balance sheet still balances.
        $this->assertSame(554167, $this->inOrganization(fn () => Statements::profitAndLoss('2026-04-01', '2027-03-31', $this->winger->id))['expense_total']);
        $sheet = $this->inOrganization(fn () => Statements::balanceSheet('2026-11-22'));
        $this->assertSame($sheet['totals']['asset'], $sheet['totals']['liability'] + $sheet['totals']['equity']);
    }

    public function test_depreciation_is_posted_once_after_the_year_ends(): void
    {
        $this->post("/money/vehicles/{$this->winger->id}/books", ['bought_on' => '2024-06-01', 'value' => '1200000', 'depreciation_rate' => '30']);
        $this->get("/vehicles/{$this->winger->id}")->assertSee('once a financial year has ended');
        $this->post("/money/vehicles/{$this->winger->id}/depreciation")->assertStatus(422);

        $this->travelTo(now('Asia/Kolkata')->setDate(2027, 4, 10));
        $this->get("/vehicles/{$this->winger->id}")->assertSee('Post depreciation to 31 Mar 2027: ₹3,60,000.00');
        $this->post("/money/vehicles/{$this->winger->id}/depreciation")->assertSessionHasNoErrors();
        $this->post("/money/vehicles/{$this->winger->id}/depreciation");   // once only
        $this->assertSame(84000000, $this->inOrganization(fn () => VehicleFinance::bookValue($this->winger)));
        $this->assertSame('2027-03-31', $this->inOrganization(fn () => JournalEntry::where('idempotency_key', 'like', 'depreciation:%')->sole()->entry_date->toDateString()));
        $this->get("/vehicles/{$this->winger->id}")->assertSee('Depreciation to 31 Mar 2027 is posted');
        $this->assertTrue($this->inOrganization(fn () => VehicleFinance::depreciation($this->winger, '2026-04-01'))['posted']);
    }

    public function test_a_vehicle_bought_during_the_books_is_paid_by_loan_and_down_payment(): void
    {
        $this->post("/money/vehicles/{$this->winger->id}/books", ['bought_on' => '2026-11-01', 'value' => '1500000', 'loan' => '1000000', 'depreciation_rate' => '30'])
            ->assertSessionHasErrors('paid_from');
        $this->post("/money/vehicles/{$this->winger->id}/books", ['bought_on' => '2026-11-01', 'value' => '1500000', 'loan' => '1600000', 'paid_from' => $this->bank->id, 'depreciation_rate' => '30'])
            ->assertSessionHasErrors('loan');
        $this->post("/money/vehicles/{$this->winger->id}/books", ['bought_on' => '2026-11-01', 'value' => '1500000', 'loan' => '1000000', 'paid_from' => $this->bank->id, 'depreciation_rate' => '30'])
            ->assertSessionHasNoErrors();

        $this->assertSame([150000000, 100000000, -50000000], $this->inOrganization(fn () => [VehicleFinance::bookValue($this->winger), VehicleFinance::loanOwed($this->winger), Ledger::balance($this->bank)]));
        // Bought 1 Nov: used 151 days by 31 Mar, under 180, so half the rate in the first year.
        $d = $this->inOrganization(fn () => VehicleFinance::depreciation($this->winger->fresh(), '2026-04-01'));
        $this->assertSame([true, 15.0, 22500000], [$d['half'], $d['rate'], $d['amount']]);
    }

    public function test_only_money_people_see_and_change_it(): void
    {
        $fleet = $this->addMember($this->organization, User::factory()->create(), 'Fleet Manager');
        $this->actingAs($fleet);
        $this->get("/vehicles/{$this->winger->id}")->assertOk()->assertDontSee('Cost and loan');
        $this->post("/money/vehicles/{$this->winger->id}/books", ['bought_on' => '2024-06-01', 'value' => '1', 'depreciation_rate' => '30'])->assertForbidden();
    }
}
