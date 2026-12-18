<?php

namespace Tests\Feature\Ledger;

use App\Domain\Expenses\Models\Expense;
use App\Domain\Identity\Models\User;
use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MoneyTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Asia/Kolkata')->setDate(2026, 11, 22)->setTime(12, 0));
        $this->owner = $this->signInWithOrganization();
        $this->organization = $this->owner->organizations()->first();
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    private function account(string $name): Account
    {
        return $this->inOrganization(fn () => Account::where('name', $name)->sole());
    }

    public function test_books_start_then_money_accounts_with_opening_balances(): void
    {
        $this->get('/money/accounts')->assertOk()->assertSee('When do your books start?')->assertSee('value="2026-04-01"', false);
        $this->post('/money/accounts', ['name' => 'Cash in hand', 'money_kind' => 'cash', 'opening_balance' => '100'])->assertSessionHasErrors('opening_balance');

        $this->put('/money/books-start', ['books_start_on' => '2026-12-01'])->assertSessionHasErrors('books_start_on');
        $this->put('/money/books-start', ['books_start_on' => '2026-04-01'])->assertSessionHasNoErrors();

        $this->post('/money/accounts', ['name' => 'Cash in hand', 'money_kind' => 'cash', 'opening_balance' => '15,000'])->assertSessionHasNoErrors();
        $this->post('/money/accounts', ['name' => 'SBI current', 'money_kind' => 'bank', 'opening_balance' => '240000'])->assertSessionHasNoErrors();
        $this->post('/money/accounts', ['name' => 'FASTag', 'money_kind' => 'wallet'])->assertSessionHasNoErrors();
        $this->post('/money/accounts', ['name' => 'FASTag', 'money_kind' => 'wallet'])->assertSessionHasErrors('name');

        $this->get('/money/accounts')->assertSee('₹15,000.00', false)->assertSee('₹2,40,000.00', false)->assertSee('₹2,55,000.00', false)
            ->assertSee('Books start on 01 Apr 2026');
        $this->assertSame(['1000', '1001', '1002'], $this->inOrganization(fn () => Account::money()->pluck('code')->all()));
        $this->assertSame('2026-04-01', $this->inOrganization(fn () => JournalEntry::first()->entry_date->toDateString()));

        // Opening balances now depend on the start date.
        $this->put('/money/books-start', ['books_start_on' => '2026-05-01'])->assertSessionHasErrors('books_start_on');
    }

    public function test_correcting_an_opening_balance_reverses_and_reposts(): void
    {
        $this->put('/money/books-start', ['books_start_on' => '2026-04-01']);
        $this->post('/money/accounts', ['name' => 'Cash in hand', 'money_kind' => 'cash', 'opening_balance' => '15000']);
        $cash = $this->account('Cash in hand');

        $this->post("/money/accounts/{$cash->id}/opening", ['opening_balance' => '12500'])->assertSessionHasNoErrors();
        $this->post("/money/accounts/{$cash->id}/opening", ['opening_balance' => '13000'])->assertRedirect();

        $this->assertSame(1300000, $this->inOrganization(fn () => Ledger::balance($cash)));
        $this->assertSame(5, $this->inOrganization(fn () => JournalEntry::count()));   // 3 openings, 2 reversals: nothing deleted
        $this->get("/money/accounts/{$cash->id}")->assertOk()->assertSee('Opening balance corrected')->assertSee('₹13,000.00', false);
    }

    public function test_transfers_move_money_once_even_on_a_double_submit(): void
    {
        $this->put('/money/books-start', ['books_start_on' => '2026-04-01']);
        $this->post('/money/accounts', ['name' => 'SBI current', 'money_kind' => 'bank', 'opening_balance' => '10000']);
        $this->post('/money/accounts', ['name' => 'FASTag', 'money_kind' => 'wallet']);
        [$bank, $fastag] = [$this->account('SBI current'), $this->account('FASTag')];
        $form = ['token' => (string) Str::uuid(), 'from_account_id' => $bank->id, 'to_account_id' => $fastag->id, 'amount' => '2000', 'transfer_on' => '2026-11-20', 'note' => 'FASTag recharge'];

        $this->post('/money/transfers', ['to_account_id' => $bank->id] + $form)->assertSessionHasErrors('to_account_id');
        $this->post('/money/transfers', ['transfer_on' => '2026-03-01'] + $form)->assertSessionHasErrors('date');
        $this->post('/money/transfers', $form)->assertSessionHasNoErrors();
        $this->post('/money/transfers', $form)->assertSessionHasNoErrors();

        $this->assertSame([800000, 200000], $this->inOrganization(fn () => [Ledger::balance($bank), Ledger::balance($fastag)]));
        $this->get("/money/accounts/{$fastag->id}")->assertSee('FASTag recharge')->assertSee('₹2,000.00', false);
    }

    public function test_trial_balance_balances_and_entries_trace_back_to_the_expense(): void
    {
        $this->put('/money/books-start', ['books_start_on' => '2026-04-01']);
        $this->post('/money/accounts', ['name' => 'FASTag', 'money_kind' => 'wallet', 'opening_balance' => '1200']);
        $fastag = $this->account('FASTag');
        $expense = $this->inOrganization(fn () => Expense::factory()->create(['paid_by' => 'office', 'category' => 'toll', 'amount_minor' => 18000, 'spent_on' => '2026-11-20']));

        // The approver picks the account an office-paid expense came out of.
        $this->post("/expenses/{$expense->id}/approve")->assertSessionHasErrors('paid_from_account_id');
        $this->post("/expenses/{$expense->id}/approve", ['paid_from_account_id' => $fastag->id])->assertSessionHasNoErrors();
        $entry = $this->inOrganization(fn () => JournalEntry::where('source_type', 'expense')->sole());

        $this->get("/expenses/{$expense->id}")->assertSee($entry->number)->assertSee('FASTag');
        $this->get("/money/entries/{$entry->id}")->assertOk()->assertSee('Toll and parking')->assertSee('Expense: Toll');
        $this->get('/money/trial-balance')->assertOk()->assertDontSee('should never happen')
            ->assertSee('Opening balances')->assertSee('Toll and parking');
        $this->get('/money/trial-balance?as_of=2026-04-30')->assertOk()->assertDontSee('Toll and parking');
        $this->assertSame(102000, $this->inOrganization(fn () => Ledger::balance($fastag)));
    }

    public function test_permissions(): void
    {
        $manager = $this->addMember($this->organization, User::factory()->create(), 'Fleet Manager');
        $accountant = $this->addMember($this->organization, User::factory()->create(), 'Accountant');

        $this->actingAs($manager)->get('/money/accounts')->assertForbidden();
        $this->actingAs($accountant)->get('/money/accounts')->assertOk()->assertSee('Money accounts');
        $this->put('/money/books-start', ['books_start_on' => '2026-04-01'])->assertSessionHasNoErrors();

        $driver = $this->inOrganization(fn () => Driver::factory()->create());
        $this->actingAs($manager)->post('/expenses', ['spent_on' => '2026-11-20', 'category' => 'toll', 'amount' => '100', 'paid_by' => 'driver'])
            ->assertSessionHasErrors('driver_id');
        $this->post('/expenses', ['spent_on' => '2026-11-20', 'category' => 'toll', 'amount' => '100', 'paid_by' => 'driver', 'driver_id' => $driver->id])
            ->assertSessionHasNoErrors();
    }
}
