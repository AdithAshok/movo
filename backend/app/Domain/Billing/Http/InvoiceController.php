<?php

namespace App\Domain\Billing\Http;

use App\Domain\Billing\Billing;
use App\Domain\Billing\Models\Invoice;
use App\Domain\Billing\Models\Receipt;
use App\Domain\Bookings\Enums\BookingStatus;
use App\Domain\Bookings\Models\Booking;
use App\Domain\Tenancy\CurrentOrganization;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class InvoiceController
{
    public function __construct(private CurrentOrganization $current) {}

    public function index(): View
    {
        return view('invoices.index');
    }

    public function create(Booking $booking): View
    {
        $this->ensureBillable($booking);

        return view('invoices.create', ['booking' => $booking->load(['customer', 'stops', 'acceptedQuotation']), 'draft' => Billing::draft($booking)]);
    }

    public function store(Request $request, Booking $booking): RedirectResponse
    {
        $this->ensureBillable($booking);
        $data = $request->validate([
            'invoice_date' => ['required', 'date', 'before_or_equal:'.$this->current->today()->toDateString()],
            'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date'],
            'lines' => ['array', 'max:20'],
            'lines.*.label' => ['nullable', 'string', 'max:255'],
            'lines.*.detail' => ['nullable', 'string', 'max:255'],
            'lines.*.amount' => ['nullable', 'string', 'max:20'],
            'expenses' => ['array'],
            'expenses.*' => ['integer'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['invoice_date.before_or_equal' => 'The invoice date cannot be in the future.']);

        $lines = [];
        foreach ($data['lines'] ?? [] as $i => $line) {
            if (blank($line['label'] ?? null) && blank($line['amount'] ?? null)) {
                continue;   // an unused blank row
            }
            $amount = $this->signedMinor($line['amount'] ?? null);
            if (blank($line['label'] ?? null) || $amount === null) {
                throw ValidationException::withMessages(["lines.{$i}.amount" => 'Each line needs a description and an amount, for example 4000 or -500 for a discount.']);
            }
            $lines[] = ['label' => $line['label'], 'detail' => $line['detail'] ?? null, 'amount_minor' => $amount];
        }

        $invoice = Billing::issue($booking, substr($data['invoice_date'], 0, 10), isset($data['due_date']) ? substr($data['due_date'], 0, 10) : null,
            $lines, array_map('intval', $data['expenses'] ?? []), $data['notes'] ?? null, $request->user());

        return to_route('invoices.show', $invoice)->with('status', "Invoice {$invoice->number} issued.");
    }

    public function show(Invoice $invoice): View
    {
        $invoice->load(['lines', 'customer', 'booking.acceptedQuotation', 'issuer']);

        return view('invoices.show', [
            'invoice' => $invoice,
            'summary' => $invoice->booking ? Billing::bookingSummary($invoice->booking) : null,
            'receipts' => $invoice->booking_id ? Receipt::with(['account', 'collector'])->where('booking_id', $invoice->booking_id)->orderBy('received_on')->get() : collect(),
            'entry' => Billing::entryFor($invoice),
        ]);
    }

    public function pdf(Invoice $invoice): Response
    {
        return Pdf::loadView('invoices.pdf', [
            'organization' => $this->current->get(),
            'invoice' => $invoice->load(['lines', 'customer', 'booking.stops']),
            'timezone' => $this->current->get()->timezone,
        ])->setPaper('a4')->setOption('isFontSubsettingEnabled', true)->stream(Str::slug($invoice->number).'.pdf');
    }

    public function cancel(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate(['cancel_reason' => ['required', 'string', 'max:255']]);
        Billing::cancelInvoice($invoice, $data['cancel_reason'], $request->user());

        return to_route('invoices.show', $invoice)->with('status', 'Invoice cancelled. Its charges can be billed again.');
    }

    public static function whatsappText(Invoice $invoice, string $timezone): string
    {
        return "Invoice {$invoice->number} · ".$invoice->invoice_date->format('d M Y')."\n"
            .($invoice->booking ? $invoice->booking->route()."\n" : '')
            .$invoice->lines->map(fn ($l) => "• {$l->label}: ".Money::format($l->amount_minor))->implode("\n")
            ."\nTotal: ".Money::format($invoice->total_minor)
            .($invoice->due_date ? "\nDue by ".$invoice->due_date->format('d M Y') : '');
    }

    private function ensureBillable(Booking $booking): void
    {
        if (! in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::Completed], true)) {
            throw ValidationException::withMessages(['booking' => 'Confirm the booking before invoicing it.']);
        }
    }

    /** "4,000" → 400000; "-500" → -50000 (a discount); null if not a valid amount. */
    private function signedMinor(?string $input): ?int
    {
        $text = trim((string) $input);
        $negative = str_starts_with($text, '-');
        $minor = Money::toMinor(ltrim($text, '-'));

        return $minor === null ? null : ($negative ? -$minor : $minor);
    }
}
