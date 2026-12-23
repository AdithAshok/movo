<?php

namespace Tests\Feature\Ledger;

use App\Domain\Expenses\Models\Expense;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\Income;
use App\Domain\Ledger\Models\MoneyCategory;
use App\Domain\Reports\Statements;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Income and expense categories: the built-in list, the business's own, income recorded by hand, and the report by category. */
class MoneyCategoryTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private Account $cash;

    private Vehicle $vehicle;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(now('Asia/Kolkata')->setDate(2026, 11, 22)->setTime(12, 0));
        $this->owner = $this->signInWithOrganization();
        $this->organization = $this->owner->organizations()->first();
        [$this->cash, $this->vehicle] = $this->inOrganization(fn () => [
            Account::factory()->create(['name' => 'Cash in hand', 'money_kind' => 'cash']),
            Vehicle::factory()->create(),
        ]);
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    private function bill(string $category, string $amount): Expense
    {
        $this->post('/expenses', ['spent_on' => '2026-11-20', 'category' => $category, 'amount' => $amount, 'paid_by' => 'office',
            'paid_from_account_id' => $this->cash->id, 'vehicle_id' => $this->vehicle->id])->assertSessionHasNoErrors();

        return $this->inOrganization(fn () => Expense::latest('id')->first());
    }

    public function test_the_business_adds_its_own_expense_category_and_it_gets_its_own_line_in_the_books(): void
    {
        $this->get('/money/categories')->assertOk()->assertSeeInOrder(['Expenses', 'Fuel', 'Toll', 'Income', 'Commission (hotels, partners)', 'Trip income']);

        $this->post('/money/categories', ['type' => 'expense', 'name' => 'AdBlue'])->assertSessionHasNoErrors();
        $this->post('/money/categories', ['type' => 'expense', 'name' => 'adblue'])->assertSessionHasErrors('name');
        $this->get('/expenses/create')->assertSee('AdBlue');

        $expense = $this->bill('adblue', '900');
        $this->assertSame(['adblue', 'approved'], [$expense->category, $expense->status->value]);
        $this->get("/expenses/{$expense->id}")->assertSee('AdBlue · ₹900.00');
        $this->inOrganization(function () {
            $account = Account::where('name', 'AdBlue')->sole();
            $this->assertSame(['expense', '6000', 90000], [$account->type, $account->code, Ledger::balance($account)]);
        });

        // Renamed, its own account follows; hidden, it leaves the forms but the bill keeps it and can still be corrected.
        $category = $this->inOrganization(fn () => MoneyCategory::where('key', 'adblue')->sole());
        $this->put("/money/categories/{$category->id}", ['name' => 'AdBlue (DEF)', 'archived' => '1'])->assertSessionHasNoErrors();
        $this->inOrganization(fn () => $this->assertSame('AdBlue (DEF)', Account::where('code', '6000')->value('name')));
        $this->get('/expenses/create')->assertDontSee('AdBlue (DEF)');
        $this->post('/expenses', ['spent_on' => '2026-11-20', 'category' => 'adblue', 'amount' => '10', 'paid_by' => 'office', 'paid_from_account_id' => $this->cash->id])
            ->assertSessionHasErrors('category');
        $this->put("/expenses/{$expense->id}", ['category' => 'adblue', 'amount' => '950', 'spent_on' => '2026-11-20', 'paid_by' => 'office', 'paid_from_account_id' => $this->cash->id])
            ->assertSessionHasNoErrors();
        $this->inOrganization(fn () => $this->assertSame(95000, Ledger::balance(Account::where('code', '6000')->sole())));

        // A built-in, shared line keeps its name when its category is renamed.
        $parking = $this->inOrganization(fn () => MoneyCategory::where('key', 'parking')->sole());
        $this->put("/money/categories/{$parking->id}", ['name' => 'Parking fees'])->assertSessionHasNoErrors();
        $this->inOrganization(fn () => $this->assertSame('Toll and parking', Ledger::account('tolls_parking')->name));
    }

    public function test_income_is_recorded_into_a_money_account_and_removed_by_reversing_it(): void
    {
        $this->get('/money/income/create')->assertOk()->assertSee('Commission (hotels, partners)')->assertSee('Vehicle hire to other operators');
        $form = ['category' => 'commission', 'amount' => '1500', 'received_on' => '2026-11-21', 'account_id' => $this->cash->id, 'description' => 'Tea County, November'];
        $this->post('/money/income', ['received_on' => '2026-11-23'] + $form)->assertSessionHasErrors('received_on');   // tomorrow
        $this->post('/money/income', ['category' => 'fuel'] + $form)->assertSessionHasErrors('category');              // an expense kind
        $this->post('/money/income', $form)->assertRedirect('/money/income')->assertSessionHas('status', 'Commission (hotels, partners) ₹1,500.00 recorded.');
        $this->get('/money/income')->assertSee('Tea County, November')->assertSee('into Cash in hand');

        $income = $this->inOrganization(fn () => Income::sole());
        $this->inOrganization(function () {
            $this->assertSame(150000, Ledger::balance($this->cash));
            $this->assertSame(150000, Ledger::balance(Account::where('name', 'Commission (hotels, partners)')->sole()));
        });

        $this->post("/money/income/{$income->id}/void")->assertSessionHasNoErrors();
        $this->post("/money/income/{$income->id}/void")->assertSessionHasNoErrors();   // twice: still one reversal
        $this->get('/money/income')->assertSee('Removed');
        $this->inOrganization(fn () => $this->assertSame(0, Ledger::balance($this->cash)));
    }

    public function test_the_report_by_category_splits_what_shares_a_line_and_equals_profit_and_loss(): void
    {
        $this->bill('fuel', '3500');
        $toll = $this->bill('toll', '180');
        $this->bill('parking', '60');
        $this->post('/money/categories', ['type' => 'expense', 'name' => 'AdBlue']);
        $this->bill('adblue', '900');
        $this->post('/money/income', ['category' => 'commission', 'amount' => '1500', 'received_on' => '2026-11-21', 'account_id' => $this->cash->id]);
        $this->inOrganization(fn () => Expense::factory()->create(['category' => 'fuel', 'amount_minor' => 99900, 'status' => 'submitted']));   // not approved: not in the books

        $this->get('/money/by-category?from=2026-11-01&to=2026-11-30')->assertOk()
            ->assertSeeInOrder(['Income', 'Commission (hotels, partners)', '₹1,500.00', 'Expenses', 'Fuel', '₹3,500.00', 'AdBlue', '₹900.00', 'Toll', '₹180.00', 'Parking', '₹60.00', 'Total expenses', '₹4,640.00', 'Loss', '₹3,140.00']);

        $report = $this->inOrganization(fn () => Statements::byCategory('2026-11-01', '2026-11-30'));
        $pnl = $this->inOrganization(fn () => Statements::profitAndLoss('2026-11-01', '2026-11-30'));
        $this->assertSame([$pnl['income_total'], $pnl['expense_total']], [$report['income_total'], $report['expense_total']]);

        // A toll corrected to parking moves with its reversal.
        $this->put("/expenses/{$toll->id}", ['category' => 'parking', 'amount' => '180', 'spent_on' => '2026-11-20', 'paid_by' => 'office', 'paid_from_account_id' => $this->cash->id])
            ->assertSessionHasNoErrors();
        $rows = collect($this->inOrganization(fn () => Statements::byCategory('2026-11-01', '2026-11-30'))['expense'])->pluck('amount', 'label');
        $this->assertSame([24000, null], [$rows['Parking'], $rows['Toll'] ?? null]);

        // One vehicle; and the spreadsheet.
        $other = $this->inOrganization(fn () => Vehicle::factory()->create());
        $this->get("/money/by-category?from=2026-11-01&to=2026-11-30&vehicle={$other->id}")->assertSee('None in this period.');
        $csv = $this->get('/money/by-category?from=2026-11-01&to=2026-11-30&format=csv')->streamedContent();
        $this->assertStringContainsString('Income,"Commission (hotels, partners)",1500.00', $csv);
        $this->assertStringContainsString('Expense,Fuel,3500.00', $csv);
    }
}
