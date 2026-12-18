<?php

namespace App\Domain\Ledger\Http;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Tenancy\CurrentOrganization;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Entries people make by hand: the owner putting money in or taking it out, a general journal entry for the
 * accountant (corrections, loans from friends, rent...), accounts of their own, and reversing those entries.
 */
class JournalController
{
    public const ROWS = 6;

    /** Hand entries go through these prefixes; anything else is reversed from its own page (invoice, receipt...). */
    public const REVERSIBLE = ['journal:', 'owner:', 'transfer:'];

    /** Customers and drivers are kept per customer and per driver by their own pages, so a journal cannot touch them. */
    private const NOT_IN_JOURNALS = ['receivables', 'drivers'];

    public function __construct(private CurrentOrganization $current) {}

    /** The owner puts money into the business (capital) or takes it out (drawings). */
    public function owner(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'uuid'],
            'direction' => ['required', Rule::in(['in', 'out'])],
            'account_id' => ['required', Rule::exists('accounts', 'id')->where('organization_id', $this->current->require())->whereNotNull('money_kind')],
            'amount' => ['required', 'string', 'max:20'],
            'entry_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->current->today()->toDateString()],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['entry_on.before_or_equal' => 'The date cannot be in the future.']);
        $amount = $this->amount($data['amount'], 'amount') ?? throw ValidationException::withMessages(['amount' => 'Enter an amount in rupees, for example 50000.']);
        $money = Account::findOrFail($data['account_id']);
        $in = $data['direction'] === 'in';

        Ledger::post("owner:{$data['token']}", $data['entry_on'], ($in ? 'Owner put money in' : 'Owner took money out').(filled($data['note'] ?? null) ? ": {$data['note']}" : ''), $in
            ? [['account' => $money, 'debit' => $amount], ['account' => 'capital', 'credit' => $amount]]
            : [['account' => 'drawings', 'debit' => $amount], ['account' => $money, 'credit' => $amount]], null, $request->user());

        return to_route('money.accounts')->with('status', Money::format($amount).($in ? " put into {$money->name} by the owner." : " taken out of {$money->name} by the owner."));
    }

    public function create(): View
    {
        foreach (array_keys(config('ledger.system')) as $key) {
            Ledger::account($key);   // system accounts are made on first use; a journal may be that first use
        }

        return view('money.journal', [
            'accounts' => $this->journalAccounts()->get(),
            'vehicles' => Vehicle::whereNull('archived_at')->orderBy('registration_no')->get(),
            'rows' => self::ROWS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'uuid'],
            'entry_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->current->today()->toDateString()],
            'narration' => ['required', 'string', 'max:255'],
            'lines' => ['required', 'array', 'max:'.self::ROWS],
            'lines.*.account_id' => ['nullable', Rule::in($this->journalAccounts()->pluck('id')->all())],
            'lines.*.debit' => ['nullable', 'string', 'max:20'],
            'lines.*.credit' => ['nullable', 'string', 'max:20'],
            'lines.*.vehicle_id' => ['nullable', Rule::exists('vehicles', 'id')->where('organization_id', $this->current->require())],
            'lines.*.memo' => ['nullable', 'string', 'max:255'],
        ], [
            'entry_on.before_or_equal' => 'The date cannot be in the future.',
            'narration.required' => 'Say what the entry is for.',
            'lines.*.account_id.in' => 'Choose an account from the list.',
        ]);

        $lines = [];
        $debits = $credits = 0;
        foreach ($data['lines'] as $i => $line) {
            $debit = $this->amount($line['debit'] ?? null, "lines.{$i}.debit");
            $credit = $this->amount($line['credit'] ?? null, "lines.{$i}.credit");
            if (blank($line['account_id'] ?? null) && ! $debit && ! $credit) {
                continue;   // an unused row
            }
            if (blank($line['account_id'] ?? null)) {
                throw ValidationException::withMessages(["lines.{$i}.account_id" => 'Choose the account for line '.($i + 1).'.']);
            }
            if ((bool) $debit === (bool) $credit) {
                throw ValidationException::withMessages(["lines.{$i}.debit" => 'Line '.($i + 1).' needs an amount in debit or credit, not both.']);
            }
            $lines[] = ['account' => Account::findOrFail($line['account_id']), 'debit' => (int) $debit, 'credit' => (int) $credit,
                'vehicle_id' => $line['vehicle_id'] ?? null, 'memo' => $line['memo'] ?? null];
            $debits += (int) $debit;
            $credits += (int) $credit;
        }
        if (count($lines) < 2) {
            throw ValidationException::withMessages(['lines' => 'An entry needs at least two lines.']);
        }
        if ($debits !== $credits) {
            throw ValidationException::withMessages(['lines' => 'Debits ('.Money::format($debits).') and credits ('.Money::format($credits).') must be equal.']);
        }

        $entry = Ledger::post("journal:{$data['token']}", $data['entry_on'], $data['narration'], $lines, null, $request->user());

        return to_route('money.entries.show', $entry)->with('status', "{$entry->number} posted.");
    }

    /** An account of the business's own (rent, a loan from a friend...), numbered in its type's range. */
    public function storeAccount(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('accounts')->where('organization_id', $this->current->require())],
            'type' => ['required', Rule::in(array_keys(Account::TYPES))],
        ], ['name.unique' => 'There is already an account with this name.']);
        [$low, $high] = config("ledger.custom_codes.{$data['type']}");

        $account = DB::transaction(function () use ($data, $low, $high) {
            $last = Account::whereBetween('code', [(string) $low, (string) $high])->whereRaw('CHAR_LENGTH(code) = ?', [strlen((string) $low)])->lockForUpdate()->max('code');
            $code = $last ? (int) $last + 1 : $low;
            if ($code > $high) {
                throw ValidationException::withMessages(['name' => 'No codes left for this type of account.']);
            }

            return Account::create(['code' => (string) $code, 'name' => $data['name'], 'type' => $data['type']]);
        });

        return to_route('money.journal.create')->with('status', "{$account->name} ({$account->code}) added.");
    }

    /** Reverse a hand-made entry (journal, owner money, transfer) on today's date. */
    public function reverse(Request $request, JournalEntry $entry): RedirectResponse
    {
        abort_unless(self::reversible($entry), 403);
        $reversal = Ledger::reverse($entry, $this->current->today()->toDateString(), "Reversal of {$entry->number}", $request->user());

        return to_route('money.entries.show', $reversal)->with('status', "{$entry->number} reversed by {$reversal->number}.");
    }

    public static function reversible(JournalEntry $entry): bool
    {
        return ! $entry->reversal_of_id && ! $entry->reversedBy()->exists()
            && array_filter(self::REVERSIBLE, fn ($prefix) => str_starts_with($entry->idempotency_key, $prefix)) !== [];
    }

    /** @return Builder<Account> */
    private function journalAccounts(): Builder
    {
        return Account::where('is_active', true)->where(fn ($q) => $q->whereNull('system_key')->orWhereNotIn('system_key', self::NOT_IN_JOURNALS))->orderBy('code');
    }

    private function amount(?string $input, string $field): ?int
    {
        if (blank($input)) {
            return null;
        }
        $minor = Money::toMinor($input);
        if (! $minor || $minor < 0) {
            throw ValidationException::withMessages([$field => 'Enter an amount in rupees, for example 2000.']);
        }

        return $minor;
    }
}
