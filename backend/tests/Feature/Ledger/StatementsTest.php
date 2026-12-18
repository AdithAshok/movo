<?php

namespace Tests\Feature\Ledger;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\Models\Account;
use App\Domain\Parties\Models\Party;
use App\Domain\People\Models\Driver;
use App\Domain\Reports\Statements;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StatementsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Party $ravi;

    private Party $anu;

    private Vehicle $winger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Asia/Kolkata')->setDate(2026, 11, 22)->setTime(12, 0));
        $this->organization = $this->signInWithOrganization()->organizations()->first();
        $this->inOrganization(function () {
            $this->ravi = Party::factory()->create(['name' => 'Ravi Menon']);
            $this->anu = Party::factory()->create(['name' => 'Anu Thomas']);
            $this->winger = Vehicle::factory()->create();
            $driver = Driver::factory()->create();
            $cash = Account::create(['code' => '1000', 'name' => 'Cash in hand', 'type' => 'asset', 'money_kind' => 'cash']);
            $post = fn (string $key, string $date, array $lines) => Ledger::post($key, $date, $key, $lines);

            $post('Opening cash', '2026-04-01', [['account' => $cash, 'debit' => 1000000], ['account' => 'opening_balance', 'credit' => 1000000]]);
            $post('Invoice 1 Ravi', '2026-07-01', [['account' => 'receivables', 'debit' => 500000, 'party_id' => $this->ravi->id], ['account' => 'trip_income', 'credit' => 500000, 'vehicle_id' => $this->winger->id]]);
            $post('Invoice 2 Ravi', '2026-10-15', [['account' => 'receivables', 'debit' => 300000, 'party_id' => $this->ravi->id], ['account' => 'trip_income', 'credit' => 300000, 'vehicle_id' => $this->winger->id]]);
            $post('Receipt Ravi', '2026-11-01', [['account' => $cash, 'debit' => 400000], ['account' => 'receivables', 'credit' => 400000, 'party_id' => $this->ravi->id]]);
            $post('Advance Anu', '2026-11-10', [['account' => $cash, 'debit' => 100000], ['account' => 'receivables', 'credit' => 100000, 'party_id' => $this->anu->id]]);
            $post('Fuel', '2026-08-01', [['account' => 'fuel', 'debit' => 200000, 'vehicle_id' => $this->winger->id], ['account' => $cash, 'credit' => 200000]]);
            $post('Stationery', '2026-08-02', [['account' => 'other_expenses', 'debit' => 50000], ['account' => $cash, 'credit' => 50000]]);
            $post('Trip pay', '2026-11-05', [['account' => 'driver_pay', 'debit' => 70000, 'vehicle_id' => $this->winger->id], ['account' => 'drivers', 'credit' => 70000, 'driver_id' => $driver->id]]);
        });
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    public function test_profit_and_loss_for_the_business_and_for_one_vehicle(): void
    {
        $pnl = $this->inOrganization(fn () => Statements::profitAndLoss('2026-04-01', '2027-03-31'));
        $this->assertSame([800000, 320000, 480000], [$pnl['income_total'], $pnl['expense_total'], $pnl['profit']]);
        $this->assertSame(['Fuel', 'Driver pay', 'Other expenses'], array_map(fn ($r) => $r['account']->name, $pnl['expense']));

        $winger = $this->inOrganization(fn () => Statements::profitAndLoss('2026-04-01', '2027-03-31', $this->winger->id));
        $this->assertSame([800000, 270000, 530000], [$winger['income_total'], $winger['expense_total'], $winger['profit']]);

        $this->get('/money/profit-and-loss')->assertOk()->assertSee('₹8,000.00')->assertSee('₹4,800.00')->assertSee('Profit');
        $this->get("/money/profit-and-loss?vehicle={$this->winger->id}&from=2026-08-01&to=2026-08-31")->assertOk()->assertSee('Loss')->assertSee('₹2,000.00');
        $this->get('/money/profit-and-loss?from=2026-09-01&to=2026-08-01')->assertSessionHasErrors('to');
    }

    public function test_the_balance_sheet_balances_and_splits_customers_and_drivers_by_sign(): void
    {
        $sheet = $this->inOrganization(fn () => Statements::balanceSheet('2026-11-22'));
        $flat = fn (string $type) => array_map(fn ($r) => [$r['label'], $r['amount']], $sheet[$type]);

        // Cash 10,000 + 4,000 + 1,000 − 2,000 − 500 = 12,500; Ravi owes 4,000.
        $this->assertSame([['Cash in hand', 1250000], ['Customers owe', 400000]], $flat('asset'));
        $this->assertSame([['Customer advances', 100000], ['Owed to drivers', 70000]], $flat('liability'));
        $this->assertSame([['Opening balances', 1000000], ['Profit not yet closed into capital', 480000]], $flat('equity'));
        $this->assertSame($sheet['totals']['asset'], $sheet['totals']['liability'] + $sheet['totals']['equity']);

        // Before Ravi paid and Anu's advance: Ravi owed 8,000.
        $earlier = $this->inOrganization(fn () => Statements::balanceSheet('2026-10-31'));
        $this->assertSame(800000, $earlier['asset'][1]['amount']);
        $this->assertSame($earlier['totals']['asset'], $earlier['totals']['liability'] + $earlier['totals']['equity']);

        $this->get('/money/balance-sheet')->assertOk()->assertSee('₹12,500.00')->assertSee('Customer advances')->assertDontSee('This should never happen');
    }

    public function test_ageing_counts_what_is_owed_against_the_newest_invoices(): void
    {
        $rows = $this->inOrganization(fn () => Statements::ageing('2026-11-22'));

        // Ravi owes 4,000: all of the 15 Oct invoice (38 days) and 1,000 of the 1 Jul one (144 days). Anu is in credit: not listed.
        $this->assertCount(1, $rows);
        $this->assertSame(['0–30 days' => 0, '31–60 days' => 300000, '61–90 days' => 0, 'Over 90 days' => 100000], $rows[0]['buckets']);
        $this->assertSame(400000, $rows[0]['total']);

        $this->get('/money/receivables')->assertOk()->assertSee('Ravi Menon')->assertDontSee('Anu Thomas')->assertSee('₹3,000.00');
    }

    public function test_a_customer_statement_carries_the_balance_forward(): void
    {
        $statement = $this->inOrganization(fn () => Statements::customer($this->ravi, '2026-10-01', '2026-11-30'));
        $this->assertSame(500000, $statement['opening']);
        $this->assertSame([800000, 400000], array_column($statement['lines'], 'balance'));
        $this->assertSame(400000, $statement['closing']);

        $this->get("/money/customers/{$this->ravi->id}?from=2026-10-01&to=2026-11-30")->assertOk()->assertSee('Brought forward')->assertSee('Amount due')->assertSee('₹4,000.00');
        $this->get("/money/customers/{$this->anu->id}")->assertOk()->assertSee('Paid in advance')->assertSee('₹1,000.00');
        $this->get("/parties/{$this->ravi->id}")->assertSee("/money/customers/{$this->ravi->id}", false);
    }

    public function test_the_day_book_lists_every_entry_and_exports_csv(): void
    {
        $this->get('/money/day-book?from=2026-11-01&to=2026-11-30')->assertOk()->assertSee('Receipt Ravi')->assertSee('Trip pay')->assertDontSee('Opening cash');
        $csv = $this->get('/money/day-book?from=2026-04-01&to=2026-11-30&format=csv')->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBFDate,Entry,Narration", $csv);
        $this->assertSame(17, substr_count($csv, "\n"));   // header + 8 entries × 2 lines
        $this->assertStringContainsString('"Opening cash"', $csv);
    }

    public function test_statements_need_money_view(): void
    {
        $driverUser = $this->addMember($this->organization, User::factory()->create(), 'Driver');
        $this->actingAs($driverUser);
        foreach (['/money/profit-and-loss', '/money/balance-sheet', '/money/receivables', '/money/day-book', "/money/customers/{$this->ravi->id}"] as $url) {
            $this->get($url)->assertForbidden();
        }
    }
}
