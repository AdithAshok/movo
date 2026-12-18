<?php

namespace Tests\Feature\Ledger;

use App\Domain\Expenses\Expenses;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Identity\Models\User;
use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Ledger\Models\JournalLine;
use App\Domain\Operations\Models\Duty;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

class LedgerTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Asia/Kolkata')->setDate(2026, 11, 22)->setTime(12, 0));
        $this->owner = $this->signInWithOrganization(['name' => 'Asha']);
        $this->organization = $this->owner->organizations()->first();
        app(CurrentOrganization::class)->set($this->organization);
    }

    private function bank(string $name = 'SBI current'): Account
    {
        return Account::factory()->create(['name' => $name, 'money_kind' => 'bank']);
    }

    public function test_a_balanced_entry_posts_once_with_a_gapless_number(): void
    {
        $bank = $this->bank();
        $lines = [['account' => $bank, 'debit' => 500000], ['account' => 'opening_balance', 'credit' => 500000]];

        $entry = Ledger::post('test:1', '2026-11-01', 'Opening', $lines);
        $again = Ledger::post('test:1', '2026-11-01', 'Opening', $lines);

        $this->assertTrue($entry->is($again));
        $this->assertSame('JV/2026-27/0001', $entry->number);
        $this->assertSame(1, JournalEntry::count());
        $this->assertSame(500000, Ledger::balance($bank));
        $this->assertSame(500000, Ledger::balance(Ledger::account('opening_balance')));
        $this->assertSame('3900', Ledger::account('opening_balance')->code);
    }

    public function test_unbalanced_or_one_sided_entries_are_refused(): void
    {
        $bank = $this->bank();

        foreach ([
            [['account' => $bank, 'debit' => 100]],
            [['account' => $bank, 'debit' => 100], ['account' => 'fuel', 'credit' => 90]],
            [['account' => $bank, 'debit' => 100, 'credit' => 100], ['account' => 'fuel', 'credit' => 0]],
            [['account' => $bank, 'debit' => -100], ['account' => 'fuel', 'credit' => -100]],
        ] as $i => $lines) {
            try {
                Ledger::post("bad:{$i}", '2026-11-01', 'Bad', $lines);
                $this->fail("Entry {$i} should have been refused.");
            } catch (InvalidArgumentException) {
                // expected
            }
        }
        $this->assertSame(0, JournalEntry::count());

        $bank->update(['is_active' => false]);
        $this->expectException(InvalidArgumentException::class);
        Ledger::post('inactive', '2026-11-01', 'x', [['account' => $bank, 'debit' => 1], ['account' => 'fuel', 'credit' => 1]]);
    }

    public function test_the_database_itself_refuses_a_two_sided_line(): void
    {
        $entry = JournalEntry::factory()->create();

        $this->expectException(QueryException::class);
        DB::table('journal_lines')->insert(['organization_id' => $this->organization->id, 'journal_entry_id' => $entry->id,
            'account_id' => $this->bank()->id, 'debit_minor' => 100, 'credit_minor' => 100]);
    }

    public function test_entries_are_immutable_and_corrected_by_one_reversal(): void
    {
        $bank = $this->bank();
        $entry = Ledger::post('t', '2026-11-01', 'Fuel', [['account' => 'fuel', 'debit' => 4200_00], ['account' => $bank, 'credit' => 4200_00]]);

        foreach ([fn () => $entry->update(['narration' => 'x']), fn () => $entry->delete(), fn () => $entry->lines()->first()->update(['debit_minor' => 1])] as $change) {
            try {
                $change();
                $this->fail('Ledger rows must not change.');
            } catch (LogicException) {
                // expected
            }
        }

        $reversal = Ledger::reverse($entry, '2026-11-02', 'Wrong bank');
        $this->assertSame($entry->id, $reversal->reversal_of_id);
        $this->assertSame(0, Ledger::balance($bank));
        $this->assertSame(0, Ledger::balance(Ledger::account('fuel')));
        $this->assertTrue(Ledger::reverse($entry, '2026-11-02', 'again')->is($reversal));   // reversed once only
        $this->expectException(ValidationException::class);
        Ledger::reverse($reversal, '2026-11-03', 'Undo the undo');
    }

    public function test_nothing_is_dated_before_the_books_start(): void
    {
        $this->organization->update(['settings' => ['books_start_on' => '2026-04-01']]);

        $this->expectException(ValidationException::class);
        Ledger::post('old', '2026-03-31', 'Last year', [['account' => 'fuel', 'debit' => 1], ['account' => $this->bank(), 'credit' => 1]]);
    }

    public function test_approved_expenses_are_booked_with_their_dimensions(): void
    {
        $bank = $this->bank();
        $driver = Driver::factory()->create();
        $duty = Duty::factory()->create(['driver_id' => $driver->id]);
        $base = ['spent_on' => '2026-11-20', 'vehicle_id' => $duty->vehicle_id, 'duty_id' => $duty->id, 'driver_id' => $driver->id];

        // The driver paid: the office now owes the driver.
        $toll = Expenses::record($base + ['category' => 'toll', 'amount' => '180', 'paid_by' => 'driver'], null, $this->owner, approve: true);
        // The office paid from the bank.
        $fuel = Expenses::record($base + ['category' => 'fuel', 'amount' => '4200', 'paid_by' => 'office', 'paid_from_account_id' => $bank->id], null, $this->owner, approve: true);
        // Waiting for approval: not in the books yet.
        Expenses::record($base + ['category' => 'parking', 'amount' => '50', 'paid_by' => 'driver'], null, $this->owner);

        $this->assertSame(-18000, Ledger::balance(Ledger::account('drivers')));
        $this->assertSame(-420000, Ledger::balance($bank));
        $this->assertSame(18000, Ledger::balance(Ledger::account('tolls_parking')));
        $this->assertSame(420000, Ledger::balance(Ledger::account('fuel')));
        $tollLine = JournalLine::where('account_id', Ledger::account('tolls_parking')->id)->sole();
        $this->assertSame([$duty->vehicle_id, $duty->id, $driver->id, $duty->booking_id], [$tollLine->vehicle_id, $tollLine->duty_id, $tollLine->driver_id, $tollLine->booking_id]);
        $this->assertSame(2, JournalEntry::count());
        $this->assertSame([$toll->id, $fuel->id], JournalEntry::orderBy('id')->pluck('source_id')->all());

        // Office-paid needs the account it came from; nothing is half-saved when it is missing.
        try {
            Expenses::record($base + ['category' => 'repair', 'amount' => '900', 'paid_by' => 'office'], null, $this->owner, approve: true);
            $this->fail('Office-paid expense without an account should be refused.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('paid_from_account_id', $e->errors());
        }
        $this->assertSame(0, Expense::where('category', 'repair')->count());
    }
}
