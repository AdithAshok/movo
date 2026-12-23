<?php

namespace App\Domain\Reports;

use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\JournalLine;
use App\Domain\Ledger\Models\MoneyCategory;
use App\Domain\Parties\Models\Party;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Financial statements read from the journal: profit and loss, balance sheet, a customer's statement and
 * receivables ageing. Nothing here writes; every figure comes from journal_lines, so the statements always
 * agree with the trial balance.
 */
final class Statements
{
    public const AGES = ['0–30 days' => 30, '31–60 days' => 60, '61–90 days' => 90, 'Over 90 days' => PHP_INT_MAX];

    /**
     * Income and expense accounts for a period, optionally only the lines for one vehicle.
     *
     * @return array{income: list<array{account: Account, amount: int}>, expense: list<array{account: Account, amount: int}>, income_total: int, expense_total: int, profit: int}
     */
    public static function profitAndLoss(string $from, string $to, ?int $vehicleId = null): array
    {
        $totals = Ledger::totals($to, $from, $vehicleId);
        $rows = ['income' => [], 'expense' => []];
        foreach (Account::whereIn('id', array_keys($totals))->whereIn('type', ['income', 'expense'])->orderBy('code')->get() as $account) {
            $amount = $account->balanceFrom($totals[$account->id]['debits'], $totals[$account->id]['credits']);
            if ($amount !== 0) {
                $rows[$account->type][] = ['account' => $account, 'amount' => $amount];
            }
        }
        $income = array_sum(array_column($rows['income'], 'amount'));
        $expense = array_sum(array_column($rows['expense'], 'amount'));

        return [...$rows, 'income_total' => $income, 'expense_total' => $expense, 'profit' => $income - $expense];
    }

    /**
     * Income and expenses of a period by category, from the books, so the totals equal profit and loss. A line
     * booked from an expense or an income takes that record's category (a corrected category moves its
     * reversal too); other lines (invoices, driver pay, depreciation) take the category posting to their
     * account, or the account's own name.
     *
     * @return array{income: list<array{label: string, amount: int}>, expense: list<array{label: string, amount: int}>, income_total: int, expense_total: int, profit: int}
     */
    public static function byCategory(string $from, string $to, ?int $vehicleId = null, ?int $driverId = null): array
    {
        $lines = JournalLine::query()
            ->join('journal_entries as e', 'e.id', '=', 'journal_lines.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'journal_lines.account_id')
            ->leftJoin('expenses as x', fn ($j) => $j->on('x.id', '=', 'e.source_id')->where('e.source_type', 'expense'))
            ->leftJoin('incomes as i', fn ($j) => $j->on('i.id', '=', 'e.source_id')->where('e.source_type', 'income'))
            ->whereIn('a.type', ['income', 'expense'])->whereBetween('e.entry_date', [$from, $to])
            ->when($vehicleId, fn ($q) => $q->where('journal_lines.vehicle_id', $vehicleId))
            ->when($driverId, fn ($q) => $q->where('journal_lines.driver_id', $driverId))
            ->groupBy('a.type', 'a.name', 'journal_lines.account_id', 'x.category', 'i.category')
            ->selectRaw('a.type, a.name, journal_lines.account_id, x.category AS x_cat, i.category AS i_cat, SUM(journal_lines.debit_minor) AS d, SUM(journal_lines.credit_minor) AS c')
            ->toBase()->get();

        $categories = MoneyCategory::listed();
        $rows = ['income' => [], 'expense' => []];
        foreach ($lines as $line) {
            $key = $line->x_cat ?? $line->i_cat ?? $categories->first(fn ($c) => $c->type === $line->type && $c->account_id === (int) $line->account_id)?->key;
            $label = $key ? MoneyCategory::label($line->type, $key) : $line->name;
            $amount = $line->type === 'income' ? (int) $line->c - (int) $line->d : (int) $line->d - (int) $line->c;
            $rows[$line->type][$label] = ($rows[$line->type][$label] ?? 0) + $amount;
        }
        $list = fn (array $byLabel) => collect($byLabel)->filter()->sortDesc()->map(fn ($amount, $label) => ['label' => (string) $label, 'amount' => $amount])->values()->all();
        $income = array_sum($rows['income']);
        $expense = array_sum($rows['expense']);

        return ['income' => $list($rows['income']), 'expense' => $list($rows['expense']), 'income_total' => $income, 'expense_total' => $expense, 'profit' => $income - $expense];
    }

    /**
     * Assets, liabilities and equity as of a date. Profit not yet closed into equity shows as one equity line,
     * so assets = liabilities + equity always. Customers and drivers are split by sign: a customer in credit
     * (paid in advance) is a liability, a driver we owe is a liability.
     *
     * @return array{asset: list<array{label: string, amount: int, account: Account|null}>, liability: list<array{label: string, amount: int, account: Account|null}>, equity: list<array{label: string, amount: int, account: Account|null}>, totals: array{asset: int, liability: int, equity: int}}
     */
    public static function balanceSheet(string $asOf): array
    {
        $totals = Ledger::totals($asOf);
        $sheet = ['asset' => [], 'liability' => [], 'equity' => []];
        $profit = 0;
        $split = ['receivables' => ['party_id', 'Customers owe', 'Customer advances'], 'drivers' => ['driver_id', 'Drivers owe or hold', 'Owed to drivers']];
        foreach (Account::whereIn('id', array_keys($totals))->orderBy('code')->get() as $account) {
            $balance = $account->balanceFrom($totals[$account->id]['debits'], $totals[$account->id]['credits']);
            if (in_array($account->type, ['income', 'expense'], true)) {
                $profit += $account->type === 'income' ? $balance : -$balance;
            } elseif (isset($split[$account->system_key])) {
                [$dimension, $owes, $owed] = $split[$account->system_key];
                $by = self::balancesBy($account, $dimension, $asOf);
                $sheet['asset'][] = ['label' => $owes, 'amount' => (int) $by->filter(fn ($b) => $b > 0)->sum(), 'account' => $account];
                $sheet['liability'][] = ['label' => $owed, 'amount' => (int) -$by->filter(fn ($b) => $b < 0)->sum(), 'account' => $account];
            } elseif ($balance !== 0) {
                $sheet[$account->type][] = ['label' => $account->name, 'amount' => $balance, 'account' => $account];
            }
        }
        $sheet['equity'][] = ['label' => 'Profit not yet closed into capital', 'amount' => $profit, 'account' => null];
        foreach ($sheet as $type => $rows) {
            $sheet[$type] = array_values(array_filter($rows, fn ($r) => $r['amount'] !== 0 || $r['account'] === null));
        }

        return [...$sheet, 'totals' => array_map(fn ($rows) => array_sum(array_column($rows, 'amount')), $sheet)];
    }

    /**
     * A customer's account for a period: the balance brought forward, each entry with a running balance, and the
     * balance carried forward. Positive balances: the customer owes; negative: they have paid in advance.
     *
     * @return array{opening: int, lines: list<array{date: string, number: string, narration: string, entry_id: int, debit: int, credit: int, balance: int}>, closing: int}
     */
    public static function customer(Party $party, string $from, string $to): array
    {
        $receivables = Ledger::account('receivables');
        $base = fn () => JournalLine::where('journal_lines.account_id', $receivables->id)->where('journal_lines.party_id', $party->id)
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id');
        $opening = (int) $base()->where('journal_entries.entry_date', '<', $from)
            ->selectRaw('COALESCE(SUM(CAST(journal_lines.debit_minor AS SIGNED) - CAST(journal_lines.credit_minor AS SIGNED)), 0) AS b')->value('b');
        $balance = $opening;
        $lines = [];
        foreach ($base()->whereBetween('journal_entries.entry_date', [$from, $to])->orderBy('journal_entries.entry_date')->orderBy('journal_entries.id')
            ->get(['journal_lines.debit_minor', 'journal_lines.credit_minor', 'journal_entries.id AS entry_id', 'journal_entries.number', 'journal_entries.entry_date', 'journal_entries.narration']) as $line) {
            $balance += $line->debit_minor - $line->credit_minor;
            $lines[] = ['date' => CarbonImmutable::parse($line->getAttribute('entry_date'))->toDateString(), 'number' => (string) $line->getAttribute('number'),
                'narration' => (string) $line->getAttribute('narration'), 'entry_id' => (int) $line->getAttribute('entry_id'),
                'debit' => $line->debit_minor, 'credit' => $line->credit_minor, 'balance' => $balance];
        }

        return ['opening' => $opening, 'lines' => $lines, 'closing' => $balance];
    }

    /**
     * What each customer owes as of a date, by age. Receipts are not tied to invoices, so the balance is matched
     * against the customer's newest charges first (what is unpaid is the most recent), and each charge is aged by
     * its entry date.
     *
     * @return list<array{party: Party, buckets: array<string, int>, total: int}> largest first
     */
    public static function ageing(string $asOf): array
    {
        $receivables = Ledger::account('receivables');
        $owing = self::balancesBy($receivables, 'party_id', $asOf)->filter(fn ($b) => $b > 0);
        $parties = Party::whereIn('id', $owing->keys())->get()->keyBy('id');
        $date = CarbonImmutable::parse($asOf);
        $rows = [];
        foreach ($owing as $partyId => $left) {
            $buckets = array_fill_keys(array_keys(self::AGES), 0);
            $charges = JournalLine::where('journal_lines.account_id', $receivables->id)->where('journal_lines.party_id', $partyId)->where('journal_lines.debit_minor', '>', 0)
                ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')->where('journal_entries.entry_date', '<=', $asOf)
                ->orderByDesc('journal_entries.entry_date')->orderByDesc('journal_entries.id')->get(['journal_lines.debit_minor', 'journal_entries.entry_date']);
            foreach ($charges as $charge) {
                if ($left <= 0) {
                    break;
                }
                $part = min($left, $charge->debit_minor);
                $days = (int) CarbonImmutable::parse($charge->getAttribute('entry_date'))->diffInDays($date);
                $label = array_key_first(array_filter(self::AGES, fn ($max) => $days <= $max));
                $buckets[$label] += $part;
                $left -= $part;
            }
            $buckets['Over 90 days'] += max(0, $left);   // only if charges were reversed oddly: keep the total right
            if ($party = $parties->get($partyId)) {
                $rows[] = ['party' => $party, 'buckets' => $buckets, 'total' => (int) $owing[$partyId]];
            }
        }
        usort($rows, fn ($a, $b) => $b['total'] <=> $a['total']);

        return $rows;
    }

    /** @return Collection<int, int> signed balance (debits − credits) of $account per $dimension, up to $asOf */
    private static function balancesBy(Account $account, string $dimension, string $asOf): Collection
    {
        return JournalLine::where('journal_lines.account_id', $account->id)
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_entries.entry_date', '<=', $asOf)
            ->groupBy("journal_lines.{$dimension}")
            ->selectRaw("COALESCE(journal_lines.{$dimension}, 0) AS dim, SUM(CAST(journal_lines.debit_minor AS SIGNED) - CAST(journal_lines.credit_minor AS SIGNED)) AS balance")
            ->toBase()->pluck('balance', 'dim')->map(fn ($b) => (int) $b);
    }
}
