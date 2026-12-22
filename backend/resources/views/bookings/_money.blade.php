{{-- Money card on the booking page: agreed, invoiced, received, due; invoices and receipts. --}}
@php
    use App\Domain\Billing\Billing;
    use App\Domain\Billing\Models\Invoice;
    use App\Domain\Billing\Models\Receipt;
    use App\Support\Money;
    $summary = Billing::bookingSummary($booking);
    $invoices = Invoice::where('booking_id', $booking->id)->orderBy('id')->get();
    $receipts = Receipt::with(['account', 'collector'])->where('booking_id', $booking->id)->orderBy('received_on')->orderBy('id')->get();
    $billable = in_array($booking->status->value, ['confirmed', 'completed'], true);
@endphp
<x-card title="Money" class="mb-4" id="money">
    <dl class="row mb-0">
        <dt class="col-7 fw-medium text-body-secondary">Agreed (quote)</dt><dd class="col-5 text-end num">{{ Money::format($summary['agreed']) }}</dd>
        <dt class="col-7 fw-medium text-body-secondary">Invoiced</dt><dd class="col-5 text-end num">{{ Money::format($summary['invoiced']) }}</dd>
        <dt class="col-7 fw-medium text-body-secondary">Received</dt><dd class="col-5 text-end num">{{ Money::format($summary['received']) }}</dd>
        @if (! $summary['invoiced'] && ! $summary['agreed'])
            <dt class="col-7 fw-semibold">No quote or invoice yet</dt><dd class="col-5 text-end num fw-semibold mb-0">{{ Money::format($summary['received']) }} paid</dd>
        @else
            <dt class="col-7 fw-semibold">{{ $summary['due'] >= 0 ? ($summary['invoiced'] ? 'Balance due' : 'Still to collect') : 'Paid in excess' }}</dt>
            <dd @class(['col-5 text-end num fw-semibold mb-0', 'text-danger-emphasis' => $summary['due'] > 0 && $summary['invoiced']])>{{ Money::format(abs($summary['due'])) }}</dd>
        @endif
    </dl>

    @if ($invoices->isNotEmpty())
        <ul class="list-unstyled mt-3 mb-0">
            @foreach ($invoices as $invoice)
                <li class="d-flex justify-content-between gap-2 py-1">
                    <a href="{{ route('invoices.show', $invoice) }}" @class(['text-decoration-line-through' => $invoice->isCancelled()])>{{ $invoice->number }}</a>
                    <span class="small text-body-secondary">{{ $invoice->isCancelled() ? 'Cancelled' : $invoice->invoice_date->format('d M Y') }} · <span class="num">{{ Money::format($invoice->total_minor) }}</span></span>
                </li>
            @endforeach
        </ul>
    @endif

    @can('billing.manage')
        @if ($billable || $booking->status->value === 'quoted')
            <div class="d-flex flex-wrap gap-2 mt-3">
                @if ($billable)
                    <x-button size="sm" icon="file-check" :href="route('invoices.create', $booking)">{{ $invoices->where('status', 'issued')->isEmpty() ? 'Create invoice' : 'Invoice remaining charges' }}</x-button>
                @endif
                <x-button size="sm" variant="secondary" icon="banknote" data-bs-toggle="modal" data-bs-target="#record-receipt">{{ $summary['invoiced'] ? 'Record payment' : 'Record advance' }}</x-button>
            </div>
        @endif
    @endcan
</x-card>
@include('receipts._list', ['receipts' => $receipts])
@can('billing.manage')
    @include('receipts._form', ['customer' => $booking->customer, 'booking' => $booking, 'suggested' => $summary['invoiced'] ? $summary['due'] : null])
@endcan
