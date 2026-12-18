<?php

namespace Tests\Feature\Ledger;

use App\Domain\Expenses\Enums\ExpenseCategory;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Parties\Models\Party;
use App\Domain\Reports\Statements;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class JournalTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Account $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Asia/Kolkata')->setDate(2026, 11, 22)->setTime(12, 0));
        $this->organization = $this->signInWithOrganization()->organizations()->first();
        $this->bank = $this->inOrganization(fn () => Account::create(['code' => '1000', 'name' => 'SBI current', 'type' => 'asset', 'money_kind' => 'bank']));
    }

    private function inOrganization(\Closure $callback): mixed
    {
        return app(CurrentOrganization::class)->runAs($this->organization, $callback);
    }

    private function balance(string $systemKeyOrName): int
    {
        return $this->inOrganization(fn () => Ledger::balance(Account::where('system_key', $systemKeyOrName)->orWhere('name', $systemKeyOrName)->sole()));
    }

    public function test_the_owner_puts_money_in_and_takes_it_out(): void
    {
        $token = (string) Str::uuid();
        $in = ['token' => $token, 'direction' => 'in', 'account_id' => $this->bank->id, 'amount' => '2,00,000', 'entry_on' => '2026-11-01', 'note' => 'Start-up money'];
        $this->post('/money/owner', $in)->assertRedirect('/money/accounts')->assertSessionHas('status');
        $this->post('/money/owner', $in);   // double submit: one entry
        $this->post('/money/owner', ['token' => (string) Str::uuid(), 'direction' => 'out', 'account_id' => $this->bank->id, 'amount' => '15000', 'entry_on' => '2026-11-20']);
        $this->post('/money/owner', ['token' => (string) Str::uuid(), 'direction' => 'out', 'account_id' => $this->bank->id, 'amount' => '100', 'entry_on' => '2026-12-01'])->assertSessionHasErrors('entry_on');

        // Drawings reduce capital: on a credit-normal equity account its balance is negative.
        $this->assertSame([18500000, 20000000, -1500000], [$this->balance('SBI current'), $this->balance('capital'), $this->balance('drawings')]);
        $sheet = $this->inOrganization(fn () => Statements::balanceSheet('2026-11-22'));
        $this->assertSame($sheet['totals']['asset'], $sheet['totals']['liability'] + $sheet['totals']['equity']);
        $this->assertSame(18500000, $sheet['totals']['equity']);   // capital less drawings
    }

    public function test_a_journal_entry_must_balance_and_can_be_reversed_once(): void
    {
        $winger = $this->inOrganization(fn () => Vehicle::factory()->create());
        $this->get('/money/journal')->assertOk()->assertSee("Owner's capital")->assertSee('Vehicle insurance')->assertDontSee('Customers (receivable)');
        $rent = $this->inOrganization(fn () => Account::where('system_key', 'repairs')->sole());
        $base = ['token' => (string) Str::uuid(), 'entry_on' => '2026-11-15', 'narration' => 'Garage bill paid from the bank'];

        $this->post('/money/journal', [...$base, 'lines' => [['account_id' => $rent->id, 'debit' => '3000', 'vehicle_id' => $winger->id], ['account_id' => $this->bank->id, 'credit' => '2500']]])
            ->assertSessionHasErrors('lines');
        $this->post('/money/journal', [...$base, 'lines' => [['account_id' => $rent->id, 'debit' => '3000', 'credit' => '3000'], ['account_id' => $this->bank->id, 'credit' => '3000']]])
            ->assertSessionHasErrors('lines.0.debit');
        $this->post('/money/journal', [...$base, 'lines' => [['account_id' => $rent->id, 'debit' => '3000']]])->assertSessionHasErrors('lines');
        $receivables = $this->inOrganization(fn () => Ledger::account('receivables'));
        $this->post('/money/journal', [...$base, 'lines' => [['account_id' => $receivables->id, 'debit' => '3000'], ['account_id' => $this->bank->id, 'credit' => '3000']]])
            ->assertSessionHasErrors('lines.0.account_id');

        $ok = [...$base, 'lines' => [['account_id' => $rent->id, 'debit' => '3,000', 'vehicle_id' => $winger->id, 'memo' => 'Brake pads'], ['account_id' => '', 'debit' => '', 'credit' => ''],
            ['account_id' => $this->bank->id, 'credit' => '3000']]];
        $this->post('/money/journal', $ok)->assertRedirect();
        $this->post('/money/journal', $ok);   // double submit
        $entry = $this->inOrganization(fn () => JournalEntry::sole());
        $this->assertSame([300000, -300000], [$this->balance('repairs'), $this->balance('SBI current')]);
        $this->assertSame(300000, $this->inOrganization(fn () => Statements::profitAndLoss('2026-11-01', '2026-11-30', $winger->id))['expense_total']);

        $this->get("/money/entries/{$entry->id}")->assertSee('Reverse');
        $this->post("/money/entries/{$entry->id}/reverse")->assertRedirect();
        $this->assertSame([0, 0], [$this->balance('repairs'), $this->balance('SBI current')]);
        $this->post("/money/entries/{$entry->id}/reverse")->assertForbidden();
        $reversal = $this->inOrganization(fn () => JournalEntry::where('reversal_of_id', $entry->id)->sole());
        $this->post("/money/entries/{$reversal->id}/reverse")->assertForbidden();
        $this->get("/money/entries/{$entry->id}")->assertDontSee('Reverse entry');

        // Entries made by other pages (an invoice here) are undone from those pages, not here.
        $invoice = $this->inOrganization(fn () => Ledger::post('invoice:1:issue', '2026-11-20', 'Invoice', [
            ['account' => 'receivables', 'debit' => 1000, 'party_id' => Party::factory()->create()->id], ['account' => 'trip_income', 'credit' => 1000]]));
        $this->post("/money/entries/{$invoice->id}/reverse")->assertForbidden();
    }

    public function test_the_business_adds_its_own_accounts_numbered_by_type(): void
    {
        $this->post('/money/ledger-accounts', ['name' => 'Office rent', 'type' => 'expense'])->assertRedirect('/money/journal');
        $this->post('/money/ledger-accounts', ['name' => 'Internet', 'type' => 'expense']);
        $this->post('/money/ledger-accounts', ['name' => 'Loan from Joseph', 'type' => 'liability']);
        $this->post('/money/ledger-accounts', ['name' => 'Office rent', 'type' => 'expense'])->assertSessionHasErrors('name');

        $this->assertEquals([2200 => 'Loan from Joseph', 6000 => 'Office rent', 6001 => 'Internet'],
            $this->inOrganization(fn () => Account::whereIn('code', ['6000', '6001', '2200'])->orderBy('code')->pluck('name', 'code')->all()));
    }

    public function test_every_expense_category_books_to_an_account(): void
    {
        foreach (ExpenseCategory::cases() as $category) {
            $key = config("ledger.expense_accounts.{$category->value}");
            $this->assertNotNull(config("ledger.system.{$key}"), "{$category->value} has no account");
        }
    }

    public function test_a_closed_period_refuses_new_entries_until_reopened(): void
    {
        $this->put('/money/books-closed', ['books_closed_until' => '2026-10-31'])->assertSessionHasErrors('books_closed_until');   // books not started
        $this->put('/money/books-start', ['books_start_on' => '2026-04-01']);
        $this->put('/money/books-closed', ['books_closed_until' => '2026-11-22'])->assertSessionHasErrors('books_closed_until');   // today is not past
        $this->put('/money/books-closed', ['books_closed_until' => '2026-03-31'])->assertSessionHasErrors('books_closed_until');
        $this->put('/money/books-closed', ['books_closed_until' => '2026-10-31'])->assertSessionHasNoErrors();
        $this->get('/money/accounts')->assertSee('Closed up to 31 Oct 2026');

        $owner = fn (string $date) => ['token' => (string) Str::uuid(), 'direction' => 'in', 'account_id' => $this->bank->id, 'amount' => '1000', 'entry_on' => $date];
        $this->post('/money/owner', $owner('2026-10-31'))->assertSessionHasErrors('date');
        $this->post('/money/owner', $owner('2026-11-01'))->assertSessionHasNoErrors();

        $this->put('/money/books-closed', ['books_closed_until' => ''])->assertSessionHasNoErrors();
        $this->post('/money/owner', $owner('2026-10-31'))->assertSessionHasNoErrors();
        $this->assertSame(200000, $this->balance('SBI current'));
    }

    public function test_only_money_managers_make_entries(): void
    {
        $bookings = $this->addMember($this->organization, User::factory()->create(), 'Booking Manager');
        $this->actingAs($bookings);
        $this->get('/money/journal')->assertForbidden();
        $this->post('/money/owner', [])->assertForbidden();
        $this->post('/money/ledger-accounts', [])->assertForbidden();
    }
}
