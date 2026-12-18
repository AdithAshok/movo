<?php

namespace App\Domain\Reports;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\JournalLine;
use App\Domain\Operations\Enums\DutyStatus;
use App\Domain\Operations\Models\Duty;
use App\Domain\Tenancy\CurrentOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Profit and money position, read only from journal_lines. Report query: the dashboard and the profit
 * report use it now, and MOVO AI will call the same methods later, so all three always agree with
 * the books. Income = income accounts (credits − debits); costs = expense accounts (debits − credits).
 * Reversals are entries too, so a cancelled invoice simply nets out (in the period it was cancelled).
 */
final class Finance
{
    /** @return array{income: int, costs: int, profit: int} */
    public static function summary(string $from, string $to): array
    {
        $row = self::totalsBy(null, $from, $to)->first() ?? ['income' => 0, 'costs' => 0];

        return ['income' => $row['income'], 'costs' => $row['costs'], 'profit' => $row['income'] - $row['costs']];
    }

    /**
     * Profit per vehicle, with km driven on completed duties in the period and profit per km.
     * Costs not linked to a vehicle (e.g. general expenses) come under key 0.
     *
     * @return Collection<int, array{vehicle: Vehicle|null, income: int, costs: int, profit: int, km: int, per_km: int|null}>
     */
    public static function byVehicle(string $from, string $to): Collection
    {
        $totals = self::totalsBy('vehicle_id', $from, $to);
        $km = self::completedDuties($from, $to)->groupBy('vehicle_id')->map(fn (Collection $d) => (int) $d->sum(fn (Duty $x) => $x->kilometres() ?? 0));
        $ids = $totals->keys()->merge($km->keys())->map(fn ($id) => (int) $id)->unique()->values();
        $vehicles = Vehicle::whereIn('id', $ids->filter())->get()->keyBy('id');

        return $ids->push(0)->unique()
            ->mapWithKeys(function ($id) use ($totals, $km, $vehicles) {
                $t = $totals[$id] ?? ['income' => 0, 'costs' => 0];
                $distance = (int) ($km[$id] ?? 0);
                $profit = $t['income'] - $t['costs'];

                return [$id => ['vehicle' => $vehicles[$id] ?? null, 'income' => $t['income'], 'costs' => $t['costs'], 'profit' => $profit,
                    'km' => $distance, 'per_km' => $distance > 0 ? intdiv($profit, $distance) : null]];
            })
            ->reject(fn ($row, $id) => $id === 0 && $row['income'] === 0 && $row['costs'] === 0)
            ->sortByDesc('profit');
    }

    /**
     * Profit per duty for every duty with income or costs in the period (key 0: not linked to a duty).
     *
     * @return Collection<int, array{duty: Duty|null, income: int, costs: int, profit: int, km: int|null}>
     */
    public static function byDuty(string $from, string $to): Collection
    {
        $totals = self::totalsBy('duty_id', $from, $to);
        $duties = Duty::with(['vehicle', 'driver', 'booking.customer', 'startReading', 'endReading'])->whereIn('id', $totals->keys()->filter())->get()->keyBy('id');

        return $totals->map(fn ($t, $id) => ['duty' => $duties[$id] ?? null, 'income' => $t['income'], 'costs' => $t['costs'],
            'profit' => $t['income'] - $t['costs'], 'km' => ($duties[$id] ?? null)?->kilometres()])
            ->sortByDesc(fn ($row) => $row['duty']?->planned_start_at->timestamp ?? 0);
    }

    /**
     * One duty's income and costs by account, all time (what the trip earned and cost).
     *
     * @return Collection<int, array{account: Account, amount: int}> income first, then costs
     */
    public static function dutyBreakdown(Duty $duty): Collection
    {
        $rows = self::lines()->where('journal_lines.duty_id', $duty->id)
            ->groupBy('journal_lines.account_id')->selectRaw('journal_lines.account_id, SUM(journal_lines.debit_minor) AS d, SUM(journal_lines.credit_minor) AS c')
            ->toBase()->get();
        $accounts = Account::whereIn('id', $rows->pluck('account_id'))->get()->keyBy('id');

        $breakdown = collect();
        foreach ($rows as $r) {
            $account = $accounts->get($r->account_id);
            $amount = $account?->balanceFrom((int) $r->d, (int) $r->c) ?? 0;
            if ($account && $amount !== 0) {
                $breakdown->push(['account' => $account, 'amount' => $amount]);
            }
        }

        return $breakdown->sortBy(fn ($r) => [$r['account']->type === 'income' ? 0 : 1, $r['account']->code])->values();
    }

    /**
     * Where the money is, today: in money accounts, owed by customers (and paid in advance),
     * owed to / held by drivers.
     *
     * @return array{money: int, customers_owe: int, customer_advances: int, drivers_owed: int, drivers_hold: int}
     */
    public static function position(): array
    {
        $totals = Ledger::totals();
        $money = Account::money()->get()->sum(fn (Account $a) => $a->balanceFrom($totals[$a->id]['debits'] ?? 0, $totals[$a->id]['credits'] ?? 0));
        $perParty = self::balancesBy('receivables', 'party_id');
        $perDriver = self::balancesBy('drivers', 'driver_id');

        return [
            'money' => (int) $money,
            'customers_owe' => (int) $perParty->filter(fn ($b) => $b > 0)->sum(),
            'customer_advances' => (int) -$perParty->filter(fn ($b) => $b < 0)->sum(),
            'drivers_owed' => (int) -$perDriver->filter(fn ($b) => $b < 0)->sum(),
            'drivers_hold' => (int) $perDriver->filter(fn ($b) => $b > 0)->sum(),
        ];
    }

    /**
     * The organisation's current financial year.
     *
     * @return array{string, string} from and to dates
     */
    public static function financialYear(): array
    {
        $current = app(CurrentOrganization::class);
        $today = $current->today();
        $month = $current->get()->fy_start_month ?? 4;
        $start = $today->month >= $month ? $today->setDate($today->year, $month, 1) : $today->setDate($today->year - 1, $month, 1);

        return [$start->toDateString(), $start->addYear()->subDay()->toDateString()];
    }

    /**
     * Income and costs grouped by a journal line dimension (or not grouped when null).
     *
     * @return Collection<int, array{income: int, costs: int}> keyed by dimension id (0 for none)
     */
    private static function totalsBy(?string $dimension, string $from, string $to): Collection
    {
        $column = $dimension ? "journal_lines.{$dimension}" : null;

        return self::lines()
            ->whereBetween('journal_entries.entry_date', [$from, $to])
            ->groupByRaw($column ? "{$column}, accounts.type" : 'accounts.type')
            ->selectRaw(($column ? "COALESCE({$column}, 0)" : '0').' AS dim, accounts.type, SUM(journal_lines.debit_minor) AS d, SUM(journal_lines.credit_minor) AS c')
            ->toBase()->get()
            ->groupBy('dim')
            ->map(fn (Collection $rows) => [
                'income' => (int) $rows->where('type', 'income')->sum(fn ($r) => $r->c - $r->d),
                'costs' => (int) $rows->where('type', 'expense')->sum(fn ($r) => $r->d - $r->c),
            ]);
    }

    /** @return Builder<JournalLine> income and expense lines with their entry and account */
    private static function lines(): Builder
    {
        return JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->whereIn('accounts.type', ['income', 'expense']);
    }

    /** @return Collection<int, int> signed balance (debits − credits) of $systemKey per $dimension */
    private static function balancesBy(string $systemKey, string $dimension): Collection
    {
        return JournalLine::where('account_id', Ledger::account($systemKey)->id)->whereNotNull($dimension)
            ->groupBy($dimension)->selectRaw("{$dimension} AS dim, SUM(CAST(debit_minor AS SIGNED) - CAST(credit_minor AS SIGNED)) AS balance")
            ->toBase()->pluck('balance', 'dim')->map(fn ($b) => (int) $b);
    }

    /** @return Collection<int, Duty> duties completed in the period (organisation-local dates) */
    private static function completedDuties(string $from, string $to): Collection
    {
        $timezone = app(CurrentOrganization::class)->get()->timezone;

        return Duty::with(['startReading', 'endReading'])->where('status', DutyStatus::Completed)
            ->whereBetween('actual_end_at', [now()->parse($from, $timezone)->startOfDay()->utc(), now()->parse($to, $timezone)->endOfDay()->utc()])
            ->get();
    }
}
