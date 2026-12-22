<?php

namespace App\Domain\Reports;

use App\Domain\Billing\Billing;
use App\Domain\Billing\Models\Receipt;
use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\Models\JournalLine;
use App\Domain\Operations\Models\Duty;
use App\Domain\People\Models\Driver;

/**
 * One trip's account, worked out from the books: what the driver earned and spent on it, what they
 * collected and were paid for it, so what is still to give them (or to get back); and the customer side.
 * Nothing is stored here: changing pay, an expense, a receipt or a payment changes the figures.
 */
final class TripAccount
{
    /**
     * driver.balance > 0: the driver holds office money for this trip; < 0: the office still owes the driver.
     *
     * @return array{
     *     driver: array{pay: int, bills: int, collected: int, paid: int, other: int, balance: int, waiting: int, waiting_count: int}|null,
     *     customer: array{agreed: int|null, invoiced: int, received: int, due: int, to_bill: int}|null,
     *     bills: array{total: int, office: int, driver: int, waiting_count: int}
     * }
     */
    public static function for(Duty $duty): array
    {
        $duty->loadMissing(['driver', 'booking.acceptedQuotation', 'expenses']);
        $live = $duty->expenses->where('status', '!=', ExpenseStatus::Rejected);
        $waiting = $duty->expenses->where('status', ExpenseStatus::Submitted);

        return [
            'driver' => $duty->driver->isOutside() ? null : self::driverSide($duty) + [
                'waiting' => (int) $waiting->where('paid_by', 'driver')->sum('amount_minor'),
                'waiting_count' => $waiting->where('paid_by', 'driver')->count(),
            ],
            'customer' => $duty->booking ? Billing::bookingSummary($duty->booking) + ['to_bill' => (int) Billing::unbilledCharges($duty->booking)->sum('amount_minor')] : null,
            'bills' => [
                'total' => (int) $live->sum('amount_minor'),
                'office' => (int) $live->where('paid_by', 'office')->sum('amount_minor'),
                'driver' => (int) $live->where('paid_by', 'driver')->sum('amount_minor'),
                'waiting_count' => $waiting->count(),
            ],
        ];
    }

    /** What is left between the office and the driver on this trip (see for()); null for another operator's driver. */
    public static function driverBalance(Duty $duty): ?int
    {
        return $duty->driver->isOutside() ? null : self::driverSide($duty)['balance'];
    }

    /**
     * The driver's ledger lines for this trip, by what posted them. Customer money the driver collected is
     * tagged with the booking only, so it counts here when the booking has this driver.
     * shortcut: a booking split between two duties of the same driver shows its collections on both; split receipts by duty if that happens.
     *
     * @return array{pay: int, bills: int, collected: int, paid: int, other: int, balance: int}
     */
    private static function driverSide(Duty $duty): array
    {
        $rows = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.account_id', Ledger::account('drivers')->id)
            ->where('journal_lines.driver_id', $duty->driver_id)
            ->where(fn ($q) => $q->where('journal_lines.duty_id', $duty->id)
                ->when($duty->booking_id, fn ($q) => $q->orWhere(fn ($q) => $q->whereNull('journal_lines.duty_id')->where('journal_lines.booking_id', $duty->booking_id))))
            ->groupBy('journal_entries.source_type')
            ->selectRaw('journal_entries.source_type, SUM(journal_lines.debit_minor) AS d, SUM(journal_lines.credit_minor) AS c')
            ->toBase()->get()->keyBy('source_type');
        $net = fn (string $morph) => isset($rows[$morph]) ? (int) $rows[$morph]->d - (int) $rows[$morph]->c : 0;   // + : driver owes more
        $known = [(new Duty)->getMorphClass(), (new Expense)->getMorphClass(), (new Receipt)->getMorphClass(), (new Driver)->getMorphClass()];

        return [
            'pay' => -$net($known[0]),
            'bills' => -$net($known[1]),
            'collected' => $net($known[2]),
            'paid' => $net($known[3]),
            'other' => (int) $rows->except($known)->sum(fn ($r) => (int) $r->d - (int) $r->c),
            'balance' => (int) $rows->sum(fn ($r) => (int) $r->d - (int) $r->c),
        ];
    }
}
