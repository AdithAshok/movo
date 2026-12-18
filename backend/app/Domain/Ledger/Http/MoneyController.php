<?php

namespace App\Domain\Ledger\Http;

use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Ledger\Models\JournalLine;
use App\Domain\Tenancy\CurrentOrganization;
use App\Support\Money;
use App\Support\Numbers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Money accounts (cash, banks, FASTag), opening balances, transfers, statements and the trial balance. */
class MoneyController
{
    public function __construct(private CurrentOrganization $current) {}

    public function accounts(): View
    {
        $accounts = Account::money()->get();
        $totals = Ledger::totals();
        $today = $this->current->today();

        return view('money.accounts', [
            'accounts' => $accounts,
            'balances' => $accounts->mapWithKeys(fn (Account $a) => [$a->id => $a->balanceFrom($totals[$a->id]['debits'] ?? 0, $totals[$a->id]['credits'] ?? 0)]),
            'booksStart' => Ledger::booksStart(),
            'suggestedStart' => substr(Numbers::financialYear($today, $month = $this->current->get()->fy_start_month ?? 4), 0, 4).sprintf('-%02d-01', $month),
            'booksStartLocked' => $this->booksStartLocked(),
        ]);
    }

    /** The books start date can change only until something depends on it. */
    /** Close the books up to a date (nothing can be posted on or before it), or reopen them with an empty date. */
    public function close(Request $request): RedirectResponse
    {
        $start = Ledger::booksStart() ?? throw ValidationException::withMessages(['books_closed_until' => 'Set when the books start first.']);
        $data = $request->validate(['books_closed_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$start, 'before:'.$this->current->today()->toDateString()]], [
            'books_closed_until.after_or_equal' => 'Choose a day on or after the books start.',
            'books_closed_until.before' => 'Only past days can be closed.',
        ]);
        $date = $data['books_closed_until'] ?? null;
        $organization = $this->current->get();
        $organization->update(['settings' => [...($organization->settings ?? []), 'books_closed_until' => $date]]);

        return to_route('money.accounts')->with('status', $date ? 'Books closed up to '.date('d M Y', (int) strtotime($date)).'.' : 'Books reopened: every day since the start can take entries.');
    }

    public function booksStart(Request $request): RedirectResponse
    {
        $data = $request->validate(['books_start_on' => ['required', 'date', 'before_or_equal:'.$this->current->today()->toDateString()]],
            ['books_start_on.before_or_equal' => 'The books cannot start in the future.']);
        $date = substr($data['books_start_on'], 0, 10);
        if ($this->booksStartLocked() || JournalEntry::where('entry_date', '<', $date)->exists()) {
            throw ValidationException::withMessages(['books_start_on' => 'Entries already depend on the current start date, so it can no longer change.']);
        }
        $organization = $this->current->get();
        $organization->update(['settings' => [...($organization->settings ?? []), 'books_start_on' => $date]]);

        return to_route('money.accounts')->with('status', 'Books start on '.date('d M Y', (int) strtotime($date)).'.');
    }

    public function storeAccount(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('accounts')->where('organization_id', $this->current->require())],
            'money_kind' => ['required', Rule::in(array_keys(Account::MONEY_KINDS))],
            'opening_balance' => ['nullable', 'string', 'max:20'],
        ], ['name.unique' => 'There is already an account with this name.']);
        $opening = $this->openingAmount($data['opening_balance'] ?? null);

        $account = DB::transaction(function () use ($data, $opening, $request) {
            $last = Account::whereNotNull('money_kind')->lockForUpdate()->max('code');
            $code = $last ? (string) ((int) $last + 1) : '1000';
            if ((int) $code > 1099) {
                throw ValidationException::withMessages(['name' => 'Up to 100 money accounts are supported.']);
            }
            $account = Account::create(['code' => $code, 'name' => $data['name'], 'type' => 'asset', 'money_kind' => $data['money_kind']]);
            if ($opening > 0) {
                $this->postOpening($account, $opening, 1, $request);
            }

            return $account;
        });

        return to_route('money.accounts')->with('status', "{$account->name} added.");
    }

    /** Correct an opening balance: the old opening entry is reversed and a new one posted. */
    public function opening(Request $request, Account $account): RedirectResponse
    {
        abort_if($account->money_kind === null, 404);
        $data = $request->validate(['opening_balance' => ['required', 'string', 'max:20']]);
        $opening = $this->openingAmount($data['opening_balance']);

        DB::transaction(function () use ($account, $opening, $request) {
            $entries = JournalEntry::where('source_type', $account->getMorphClass())->where('source_id', $account->id)
                ->where('idempotency_key', 'like', 'opening:%')->lockForUpdate()->get();
            if ($current = $entries->first(fn (JournalEntry $e) => ! JournalEntry::where('reversal_of_id', $e->id)->exists())) {
                Ledger::reverse($current, $current->entry_date->toDateString(), "Opening balance corrected: {$account->name}", $request->user());
            }
            if ($opening > 0) {
                $this->postOpening($account, $opening, $entries->count() + 1, $request);
            }
        });

        return to_route('money.accounts.show', $account)->with('status', 'Opening balance updated.');
    }

    /** Cash deposited in the bank, FASTag top-up from the bank, cash withdrawn... */
    public function transfer(Request $request): RedirectResponse
    {
        $money = fn () => Rule::exists('accounts', 'id')->where('organization_id', $this->current->require())->whereNotNull('money_kind');
        $data = $request->validate([
            'token' => ['required', 'uuid'],
            'from_account_id' => ['required', $money()],
            'to_account_id' => ['required', $money(), 'different:from_account_id'],
            'amount' => ['required', 'string', 'max:20'],
            'transfer_on' => ['required', 'date', 'before_or_equal:'.$this->current->today()->toDateString()],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['to_account_id.different' => 'Choose two different accounts.', 'transfer_on.before_or_equal' => 'The date cannot be in the future.']);
        $amount = Money::toMinor($data['amount']);
        if (! $amount) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount in rupees, for example 2000.']);
        }
        [$from, $to] = [Account::findOrFail($data['from_account_id']), Account::findOrFail($data['to_account_id'])];

        // The form token makes a double-click post one transfer, not two.
        Ledger::post("transfer:{$data['token']}", substr($data['transfer_on'], 0, 10), "Transfer {$from->name} → {$to->name}".(filled($data['note'] ?? null) ? ": {$data['note']}" : ''), [
            ['account' => $to, 'debit' => $amount, 'memo' => $data['note'] ?? null],
            ['account' => $from, 'credit' => $amount, 'memo' => $data['note'] ?? null],
        ], null, $request->user());

        return to_route('money.accounts')->with('status', Money::format($amount)." moved from {$from->name} to {$to->name}.");
    }

    /** Statement of any account, newest first, with the running balance after each line. */
    public function account(Account $account): View
    {
        $lines = JournalLine::query()->where('journal_lines.account_id', $account->id)
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->select('journal_lines.*', 'journal_entries.number', 'journal_entries.entry_date', 'journal_entries.narration')
            ->selectRaw('SUM(CAST(journal_lines.debit_minor AS SIGNED) - CAST(journal_lines.credit_minor AS SIGNED)) OVER (ORDER BY journal_entries.entry_date, journal_entries.id, journal_lines.id) AS running')
            ->orderByDesc('journal_entries.entry_date')->orderByDesc('journal_entries.id')->orderByDesc('journal_lines.id')
            ->paginate(50);

        return view('money.account', ['account' => $account, 'lines' => $lines, 'balance' => Ledger::balance($account)]);
    }

    public function trialBalance(Request $request): View
    {
        $asOf = $request->date('as_of')?->toDateString() ?? $this->current->today()->toDateString();
        $totals = Ledger::totals($asOf);
        $accounts = Account::whereIn('id', array_keys($totals))->orWhere(fn (Builder $q) => $q->whereNotNull('money_kind'))->orderBy('code')->get();

        return view('money.trial-balance', ['accounts' => $accounts, 'totals' => $totals, 'asOf' => $asOf]);
    }

    public function entry(JournalEntry $entry): View
    {
        return view('money.entry', ['entry' => $entry->load(['lines.account', 'lines.vehicle', 'lines.duty', 'lines.driver', 'lines.party', 'lines.booking', 'poster', 'reversalOf', 'reversedBy'])]);
    }

    private function postOpening(Account $account, int $amount, int $version, Request $request): void
    {
        $start = Ledger::booksStart() ?? throw ValidationException::withMessages(['opening_balance' => 'Set the date the books start before entering opening balances.']);
        Ledger::post("opening:{$account->id}:{$version}", $start, "Opening balance: {$account->name}", [
            ['account' => $account, 'debit' => $amount],
            ['account' => 'opening_balance', 'credit' => $amount],
        ], $account, $request->user());
    }

    private function openingAmount(?string $input): int
    {
        if (blank($input)) {
            return 0;
        }

        return Money::toMinor($input) ?? throw ValidationException::withMessages(['opening_balance' => 'Enter an amount in rupees, for example 25000.']);
    }

    private function booksStartLocked(): bool
    {
        return JournalEntry::where('idempotency_key', 'like', 'opening:%')->exists();
    }
}
