<?php

namespace App\Domain\Billing;

use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\InvoiceLine;
use App\Domain\Billing\Models\Receipt;
use App\Domain\Bookings\Models\Booking;
use App\Domain\Bookings\QuoteCalculator;
use App\Domain\Expenses\Enums\ExpenseCategory;
use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Identity\Models\User;
use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Ledger\Models\JournalLine;
use App\Domain\Operations\Enums\DutyStatus;
use App\Domain\Operations\Models\Duty;
use App\Domain\Parties\Models\Party;
use App\Domain\Tenancy\CurrentOrganization;
use App\Support\Numbers;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Invoices and receipts, and how they reach the books.
 *
 * Customers have one receivable balance: invoices debit it, receipts credit it. A receipt before
 * the invoice (an advance) simply leaves the customer in credit until the invoice is issued.
 * Advances stay in the customer account; the balance sheet (Statements::balanceSheet) shows customers in credit as a liability.
 */
final class Billing
{
    /**
     * The invoice as MOVO would draft it: the agreed tariff from the accepted quote, re-priced with
     * the km actually driven (odometer), plus every approved billable expense not yet invoiced.
     *
     * @return array{trip: list<array{label: string, detail: string, amount_minor: int}>, charges: Collection<int, Expense>, actual_km: int|null, quoted_km: int|null}
     */
    public static function draft(Booking $booking): array
    {
        $charges = self::unbilledCharges($booking);
        $quote = $booking->acceptedQuotation;
        if (! $quote) {
            return ['trip' => [], 'charges' => $charges, 'actual_km' => null, 'quoted_km' => null];
        }

        $duties = $booking->duties()->with(['startReading', 'endReading'])->where('status', DutyStatus::Completed)->get();
        $actualKm = $duties->isNotEmpty() ? (int) $duties->sum(fn (Duty $d) => $d->kilometres() ?? 0) : null;
        $permitsAtActuals = $charges->contains(fn (Expense $e) => in_array($e->category, [ExpenseCategory::Permit->value, ExpenseCategory::BorderTax->value], true));

        $trip = QuoteCalculator::calculate([
            ...$quote->only(['basis', 'base_minor', 'included_km', 'extra_km_minor', 'days', 'nights', 'driver_bata_minor', 'night_halt_minor', 'discount_minor']),
            'estimated_km' => $actualKm ?? $quote->estimated_km,
            'permit_minor' => $permitsAtActuals ? 0 : $quote->permit_minor,   // the actual permit bills replace the estimate
        ])['lines'];

        return ['trip' => $trip, 'charges' => $charges, 'actual_km' => $actualKm, 'quoted_km' => $quote->estimated_km];
    }

    /** @return Collection<int, Expense> approved, billable, not yet on an invoice */
    public static function unbilledCharges(Booking $booking): Collection
    {
        return Expense::whereIn('duty_id', $booking->duties()->select('id'))
            ->where('status', ExpenseStatus::Approved)->where('billable', true)->whereNull('invoice_id')
            ->orderBy('spent_on')->orderBy('id')->get();
    }

    /**
     * Issue an invoice for a booking and post it: debit the customer; credit trip income and
     * "charges recovered" separately, so tolls passed on at cost do not look like profit.
     *
     * @param  list<array{label: string, detail: string|null, amount_minor: int}>  $tripLines
     * @param  list<int>  $expenseIds  billable expenses to pass on at actuals
     */
    public static function issue(Booking $booking, string $date, ?string $dueDate, array $tripLines, array $expenseIds, ?string $notes, User $by): Invoice
    {
        return DB::transaction(function () use ($booking, $date, $dueDate, $tripLines, $expenseIds, $notes, $by) {
            Booking::lockForUpdate()->findOrFail($booking->id);   // one invoice at a time per booking
            $charges = self::unbilledCharges($booking)->whereIn('id', $expenseIds);
            if ($charges->count() !== count(array_unique($expenseIds))) {
                throw ValidationException::withMessages(['expenses' => 'Some of the selected charges were billed or changed meanwhile. Reload and try again.']);
            }
            $tripTotal = array_sum(array_column($tripLines, 'amount_minor'));
            $chargeTotal = (int) $charges->sum('amount_minor');
            if ($tripTotal < 0) {
                throw ValidationException::withMessages(['lines' => 'The discount cannot be larger than the fare.']);
            }
            if ($tripTotal + $chargeTotal <= 0) {
                throw ValidationException::withMessages(['lines' => 'Add at least one line with an amount.']);
            }

            $invoice = Invoice::create([
                'number' => Numbers::next('INV', CarbonImmutable::parse($date)),
                'party_id' => $booking->party_id, 'booking_id' => $booking->id,
                'invoice_date' => $date, 'due_date' => $dueDate, 'total_minor' => $tripTotal + $chargeTotal,
                'notes' => $notes, 'issued_by' => $by->id,
            ]);
            $position = 0;
            foreach ($tripLines as $line) {
                InvoiceLine::create(['invoice_id' => $invoice->id, 'position' => ++$position, 'kind' => 'trip', ...$line]);
            }
            foreach ($charges as $expense) {
                InvoiceLine::create(['invoice_id' => $invoice->id, 'position' => ++$position, 'kind' => 'charge', 'expense_id' => $expense->id,
                    'label' => $expense->categoryName(), 'detail' => trim($expense->spent_on->format('d M').' '.($expense->description ?? '')),
                    'amount_minor' => $expense->amount_minor]);
                $expense->forceFill(['invoice_id' => $invoice->id])->save();
            }

            $dimensions = ['booking_id' => $booking->id, 'party_id' => $booking->party_id, ...self::dutyDimensions($booking)];
            Ledger::post("invoice:{$invoice->id}", $date, "Invoice {$invoice->number}: {$booking->customer->name}", array_values(array_filter([
                ['account' => 'receivables', 'debit' => $invoice->total_minor, ...$dimensions],
                $tripTotal > 0 ? ['account' => 'trip_income', 'credit' => $tripTotal, ...$dimensions] : null,
                $chargeTotal > 0 ? ['account' => 'charges_recovered', 'credit' => $chargeTotal, ...$dimensions] : null,
            ])), $invoice, $by);

            return $invoice;
        });
    }

    /** Cancel: the ledger entry is reversed and the charges become billable again. Nothing is deleted. */
    public static function cancelInvoice(Invoice $invoice, string $reason, User $by): void
    {
        DB::transaction(function () use ($invoice, $reason, $by) {
            $locked = Invoice::lockForUpdate()->findOrFail($invoice->id);
            if ($locked->isCancelled()) {
                throw ValidationException::withMessages(['invoice' => 'This invoice is already cancelled.']);
            }
            Ledger::reverse(self::entryFor($invoice), app(CurrentOrganization::class)->today()->toDateString(), "Invoice {$invoice->number} cancelled: {$reason}", $by);
            Expense::where('invoice_id', $invoice->id)->get()->each(fn (Expense $e) => $e->forceFill(['invoice_id' => null])->save());
            $invoice->forceFill(['status' => 'cancelled', 'cancel_reason' => $reason])->save();
        });
    }

    /**
     * Record money received. $into is a money account, or a driver id when the driver collected it.
     *
     * @param  array{party_id: int, booking_id: int|null, received_on: string, amount_minor: int, method: string, account_id: int|null, collected_by_driver_id: int|null, reference: string|null, notes: string|null}  $data
     */
    public static function receive(array $data, User $by): Receipt
    {
        if (($data['account_id'] === null) === ($data['collected_by_driver_id'] === null)) {
            throw ValidationException::withMessages(['into' => 'Choose where the money went: a money account or the driver who collected it.']);
        }

        return DB::transaction(function () use ($data, $by) {
            $receipt = Receipt::create([...$data, 'number' => Numbers::next('RC', CarbonImmutable::parse($data['received_on'])), 'recorded_by' => $by->id]);
            $customer = Party::findOrFail($data['party_id']);
            $dimensions = ['party_id' => $data['party_id'], 'booking_id' => $data['booking_id']];

            Ledger::post("receipt:{$receipt->id}", $data['received_on'], "Receipt {$receipt->number}: {$customer->name}", [
                $data['account_id']
                    ? ['account' => Account::money()->findOrFail($data['account_id']), 'debit' => $data['amount_minor'], ...$dimensions]
                    : ['account' => 'drivers', 'debit' => $data['amount_minor'], 'driver_id' => $data['collected_by_driver_id'], ...$dimensions],
                ['account' => 'receivables', 'credit' => $data['amount_minor'], ...$dimensions],
            ], $receipt, $by);

            return $receipt;
        });
    }

    public static function cancelReceipt(Receipt $receipt, string $reason, User $by): void
    {
        DB::transaction(function () use ($receipt, $reason, $by) {
            $locked = Receipt::lockForUpdate()->findOrFail($receipt->id);
            if ($locked->isCancelled()) {
                throw ValidationException::withMessages(['receipt' => 'This receipt is already cancelled.']);
            }
            Ledger::reverse(self::entryFor($receipt), app(CurrentOrganization::class)->today()->toDateString(), "Receipt {$receipt->number} cancelled: {$reason}", $by);
            $receipt->forceFill(['status' => 'cancelled', 'cancel_reason' => $reason])->save();
        });
    }

    /**
     * Money position of a booking, from its documents (they post to the ledger 1:1).
     *
     * @return array{agreed: int|null, invoiced: int, received: int, due: int}
     */
    public static function bookingSummary(Booking $booking): array
    {
        $invoiced = (int) Invoice::where('booking_id', $booking->id)->where('status', 'issued')->sum('total_minor');
        $received = (int) Receipt::where('booking_id', $booking->id)->where('status', 'received')->sum('amount_minor');

        return ['agreed' => $booking->acceptedQuotation?->total_minor, 'invoiced' => $invoiced, 'received' => $received,
            'due' => ($invoiced ?: (int) $booking->acceptedQuotation?->total_minor) - $received];
    }

    /** What the customer owes (positive) or has paid in advance (negative), from the ledger. */
    public static function customerBalance(Party $party): int
    {
        $t = JournalLine::where('account_id', Ledger::account('receivables')->id)->where('party_id', $party->id)
            ->selectRaw('COALESCE(SUM(debit_minor), 0) AS d, COALESCE(SUM(credit_minor), 0) AS c')->toBase()->first();

        return (int) ($t->d ?? 0) - (int) ($t->c ?? 0);
    }

    public static function entryFor(Invoice|Receipt $document): JournalEntry
    {
        return JournalEntry::where('source_type', $document->getMorphClass())->where('source_id', $document->id)->whereNull('reversal_of_id')->firstOrFail();
    }

    /**
     * Income is tagged with the duty and vehicle when the booking ran as one duty.
     * shortcut: multi-duty bookings carry only the booking; split income per duty in the profit report (R3.4) if needed.
     *
     * @return array{duty_id?: int, vehicle_id?: int}
     */
    private static function dutyDimensions(Booking $booking): array
    {
        $duties = $booking->duties()->where('status', '!=', DutyStatus::Cancelled)->get(['id', 'vehicle_id']);

        return $duties->count() === 1 ? ['duty_id' => $duties[0]->id, 'vehicle_id' => $duties[0]->vehicle_id] : [];
    }
}
