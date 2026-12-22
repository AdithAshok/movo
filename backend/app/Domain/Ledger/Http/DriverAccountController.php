<?php

namespace App\Domain\Ledger\Http;

use App\Domain\Ledger\DriverAccounts;
use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Ledger\Models\JournalLine;
use App\Domain\Operations\Models\Duty;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\CurrentOrganization;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Driver accounts: what each driver is owed or holds, the statement behind it, and settling up. */
class DriverAccountController
{
    public function __construct(private CurrentOrganization $current) {}

    public function index(): View
    {
        $balances = DriverAccounts::balances();
        $drivers = Driver::where(fn ($q) => $q->whereNull('archived_at')->orWhereIn('id', array_keys(array_filter($balances))))->orderBy('name')->get();

        return view('money.drivers', ['drivers' => $drivers, 'balances' => $balances]);
    }

    public function show(Driver $driver): View
    {
        $lines = JournalLine::query()
            ->where('journal_lines.account_id', Ledger::account('drivers')->id)->where('journal_lines.driver_id', $driver->id)
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->select('journal_lines.*', 'journal_entries.number', 'journal_entries.entry_date', 'journal_entries.narration', 'journal_entries.idempotency_key', 'journal_entries.reversal_of_id')
            ->selectRaw('SUM(CAST(journal_lines.debit_minor AS SIGNED) - CAST(journal_lines.credit_minor AS SIGNED)) OVER (ORDER BY journal_entries.entry_date, journal_entries.id, journal_lines.id) AS running')
            ->selectRaw('EXISTS (SELECT 1 FROM journal_entries r WHERE r.reversal_of_id = journal_entries.id) AS is_reversed')
            ->orderByDesc('journal_entries.entry_date')->orderByDesc('journal_entries.id')->orderByDesc('journal_lines.id')
            ->paginate(50);

        return view('money.driver', ['driver' => $driver, 'lines' => $lines, 'balance' => DriverAccounts::balance($driver), 'moneyAccounts' => Account::money()->get()]);
    }

    /** Pay the driver (trip pay, or an advance) or receive money from them (collected cash, unused advance). */
    public function move(Request $request, Driver $driver): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'uuid'],
            'direction' => ['required', Rule::in(['pay', 'receive'])],
            'amount' => ['required', 'string', 'max:20'],
            'account_id' => ['required', Rule::exists('accounts', 'id')->where('organization_id', $this->current->require())->whereNotNull('money_kind')],
            'moved_on' => ['required', 'date', 'before_or_equal:'.$this->current->today()->toDateString()],
            'note' => ['nullable', 'string', 'max:255'],
            'duty_id' => ['nullable', Rule::exists('duties', 'id')->where('organization_id', $this->current->require())],
        ], ['moved_on.before_or_equal' => 'The date cannot be in the future.', 'account_id.required' => 'Choose the money account.']);
        $amount = Money::toMinor($data['amount']) ?: throw ValidationException::withMessages(['amount' => 'Enter an amount in rupees, for example 1500.']);
        $duty = isset($data['duty_id']) ? Duty::findOrFail($data['duty_id']) : null;

        DriverAccounts::move($driver, $data['direction'], $amount, Account::findOrFail($data['account_id']), substr($data['moved_on'], 0, 10), $data['note'] ?? null, $data['token'], $request->user(), $duty);

        return ($duty ? to_route('duties.show', $duty) : to_route('money.drivers.show', $driver))
            ->with('status', ($data['direction'] === 'pay' ? 'Paid ' : 'Received ').Money::format($amount).'.');
    }

    /** Undo a payment or handover entered by mistake (reversed, never deleted). Trip pay and receipts are changed at their source. */
    public function undo(Request $request, Driver $driver, JournalEntry $entry): RedirectResponse
    {
        abort_unless($entry->source_type === $driver->getMorphClass() && $entry->source_id === $driver->id && str_starts_with($entry->idempotency_key, 'driver:'), 404);
        Ledger::reverse($entry, $this->current->today()->toDateString(), "Undone: {$entry->narration}", $request->user());

        return to_route('money.drivers.show', $driver)->with('status', "{$entry->number} undone.");
    }
}
