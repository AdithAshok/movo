<?php

namespace App\Domain\Ledger;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Ledger\Models\JournalLine;
use App\Domain\Reports\Finance;
use App\Domain\Tenancy\CurrentOrganization;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * A vehicle as an asset in the books: its cost (or book value when the books start), its loan, EMIs split into
 * interest and principal, and yearly depreciation by written-down value. Every line carries the vehicle, so
 * vehicle profit includes its interest and depreciation.
 *
 * shortcut: one loan per vehicle (the loan balance is per vehicle, not per loan); add a loans table if a
 * vehicle ever has two at once.
 */
final class VehicleFinance
{
    public static function inBooks(Vehicle $vehicle): bool
    {
        return JournalEntry::where('idempotency_key', "vehicle-asset:{$vehicle->id}")->exists();
    }

    /** Cost less depreciation, as of a date (today by default). */
    public static function bookValue(Vehicle $vehicle, ?string $asOf = null): int
    {
        return self::balance('vehicles', $vehicle, $asOf);
    }

    public static function loanOwed(Vehicle $vehicle, ?string $asOf = null): int
    {
        return self::balance('vehicle_loans', $vehicle, $asOf);
    }

    /**
     * Records the vehicle and its loan. Bought before the books start: its book value and the loan still owed on
     * that day are opening balances. Bought since: the cost is paid by the loan plus a down payment from $paidFrom.
     */
    public static function putInBooks(Vehicle $vehicle, int $value, int $loan, string $boughtOn, ?Account $paidFrom, User $by): JournalEntry
    {
        $start = Ledger::booksStart() ?? throw ValidationException::withMessages(['value' => 'Set the date the books start (Money accounts) first.']);
        if ($loan > $value && $boughtOn >= $start) {
            throw ValidationException::withMessages(['loan' => 'The loan cannot be more than the price.']);
        }
        $dim = ['vehicle_id' => $vehicle->id];
        $lines = [['account' => 'vehicles', 'debit' => $value, ...$dim]];
        if ($loan > 0) {
            $lines[] = ['account' => 'vehicle_loans', 'credit' => $loan, ...$dim];
        }
        if ($boughtOn < $start) {
            $difference = $value - $loan;   // what the owner has in the vehicle
            if ($difference !== 0) {
                $lines[] = ['account' => 'opening_balance', $difference > 0 ? 'credit' : 'debit' => abs($difference)];
            }
            $date = $start;
            $narration = "Opening balance: {$vehicle->displayRegistration()} and its loan";
        } else {
            if ($value > $loan) {
                $lines[] = ['account' => $paidFrom ?? throw ValidationException::withMessages(['paid_from' => 'Choose the account the down payment came from.']), 'credit' => $value - $loan];
            }
            $date = $boughtOn;
            $narration = "Bought {$vehicle->displayRegistration()}";
        }

        return Ledger::post("vehicle-asset:{$vehicle->id}", $date, $narration, $lines, $vehicle, $by);
    }

    /** One month's interest on what is owed, at the loan's rate. The bank's own split can differ a little: it is editable. */
    public static function suggestedInterest(Vehicle $vehicle, ?string $asOf = null): int
    {
        return (int) round(self::loanOwed($vehicle, $asOf) * (float) $vehicle->loan_rate / 100 / 12);
    }

    public static function payEmi(Vehicle $vehicle, int $amount, int $interest, Account $paidFrom, string $date, string $token, User $by): JournalEntry
    {
        $principal = $amount - $interest;
        if ($interest < 0 || $principal < 0) {
            throw ValidationException::withMessages(['interest' => 'Interest must be between zero and the amount paid.']);
        }
        if ($principal > self::loanOwed($vehicle, $date)) {
            throw ValidationException::withMessages(['amount' => 'This pays back more than the loan still owed ('.Money::format(self::loanOwed($vehicle, $date)).').']);
        }
        $dim = ['vehicle_id' => $vehicle->id];
        $lines = array_values(array_filter([
            $principal > 0 ? ['account' => 'vehicle_loans', 'debit' => $principal, ...$dim] : null,
            $interest > 0 ? ['account' => 'loan_interest', 'debit' => $interest, ...$dim] : null,
            ['account' => $paidFrom, 'credit' => $amount],
        ]));

        return Ledger::post("emi:{$token}", $date, "EMI {$vehicle->displayRegistration()}".($vehicle->loan_lender ? " to {$vehicle->loan_lender}" : ''), $lines, $vehicle, $by);
    }

    /**
     * Depreciation for the financial year starting $fyStart: book value at the year end × rate, half the rate when
     * the vehicle was bought in that year and used under 180 days (the Income Tax Act rule).
     *
     * @return array{from: string, to: string, base: int, rate: float, half: bool, amount: int, posted: bool}
     */
    public static function depreciation(Vehicle $vehicle, string $fyStart): array
    {
        $from = CarbonImmutable::parse($fyStart);
        $to = $from->addYear()->subDay();
        $posted = JournalEntry::where('idempotency_key', self::depreciationKey($vehicle, $fyStart))->exists();
        $base = self::bookValue($vehicle, $to->toDateString()) + ($posted ? self::depreciationPosted($vehicle, $fyStart) : 0);
        $bought = $vehicle->purchase_date ? CarbonImmutable::parse($vehicle->purchase_date) : null;
        $half = $bought !== null && $bought->betweenIncluded($from, $to) && $bought->diffInDays($to) + 1 < 180;
        $rate = (float) $vehicle->depreciation_rate * ($half ? 0.5 : 1);

        return ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'base' => $base, 'rate' => $rate, 'half' => $half,
            'amount' => (int) round($base * $rate / 100), 'posted' => $posted];
    }

    /** The most recent financial year that has ended, for the depreciation button; null before the first one ends. */
    public static function lastEndedYear(): ?string
    {
        [$currentStart] = Finance::financialYear();
        $previous = CarbonImmutable::parse($currentStart)->subYear()->toDateString();
        $start = Ledger::booksStart();

        return $start !== null && CarbonImmutable::parse($previous)->addYear()->subDay()->toDateString() >= $start ? $previous : null;
    }

    public static function postDepreciation(Vehicle $vehicle, string $fyStart, User $by): JournalEntry
    {
        $d = self::depreciation($vehicle, $fyStart);
        if ($d['to'] > app(CurrentOrganization::class)->today()->toDateString()) {
            throw ValidationException::withMessages(['depreciation' => 'Depreciation is posted after the financial year ends.']);
        }
        if ($d['amount'] <= 0) {
            throw ValidationException::withMessages(['depreciation' => 'Nothing to depreciate: the vehicle has no book value at the year end.']);
        }

        return Ledger::post(self::depreciationKey($vehicle, $fyStart), $d['to'], "Depreciation {$vehicle->displayRegistration()} {$d['from']} to {$d['to']} at {$d['rate']}%", [
            ['account' => 'depreciation', 'debit' => $d['amount'], 'vehicle_id' => $vehicle->id],
            ['account' => 'vehicles', 'credit' => $d['amount'], 'vehicle_id' => $vehicle->id],
        ], $vehicle, $by);
    }

    private static function depreciationKey(Vehicle $vehicle, string $fyStart): string
    {
        return "depreciation:{$vehicle->id}:{$fyStart}";
    }

    private static function depreciationPosted(Vehicle $vehicle, string $fyStart): int
    {
        return (int) JournalLine::whereHas('entry', fn ($q) => $q->where('idempotency_key', self::depreciationKey($vehicle, $fyStart)))
            ->where('account_id', Ledger::account('depreciation')->id)->sum('debit_minor');
    }

    private static function balance(string $systemKey, Vehicle $vehicle, ?string $asOf): int
    {
        $account = Ledger::account($systemKey);
        $row = JournalLine::where('journal_lines.account_id', $account->id)->where('journal_lines.vehicle_id', $vehicle->id)
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->when($asOf, fn ($q) => $q->where('journal_entries.entry_date', '<=', $asOf))
            ->selectRaw('COALESCE(SUM(journal_lines.debit_minor), 0) AS d, COALESCE(SUM(journal_lines.credit_minor), 0) AS c')->toBase()->first();

        return $account->balanceFrom((int) ($row->d ?? 0), (int) ($row->c ?? 0));
    }
}
