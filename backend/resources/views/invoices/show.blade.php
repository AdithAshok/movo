@php
    use App\Domain\Billing\Http\InvoiceController;
    use App\Support\Money;
    $timezone = app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone;
    $customer = $invoice->customer;
@endphp

<x-layouts::app :title="$invoice->number">
    <div class="page-header">
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <h1>{{ $invoice->number }}</h1>
                @if ($invoice->isCancelled())
                    <x-status tone="neutral" icon="circle-x">Cancelled</x-status>
                @else
                    <x-status tone="success" icon="file-check">Issued</x-status>
                @endif
            </div>
            <p class="text-body-secondary mb-0 mt-1">
                {{ $invoice->invoice_date->format('d M Y') }} · @can('parties.view')<a href="{{ route('parties.show', $customer) }}">{{ $customer->name }}</a>@else{{ $customer->name }}@endcan
                @if ($invoice->booking) · <a href="{{ route('bookings.show', $invoice->booking) }}">{{ $invoice->booking->number }}</a>@endif
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <x-button variant="secondary" icon="file-text" :href="route('invoices.pdf', $invoice)" target="_blank" rel="noopener">PDF</x-button>
            @if ($customer->phone && ! $invoice->isCancelled())
                <x-button variant="secondary" icon="message-circle" target="_blank" rel="noopener"
                    :href="'https://wa.me/'.ltrim($customer->phone, '+').'?text='.rawurlencode(InvoiceController::whatsappText($invoice, $timezone))">WhatsApp</x-button>
            @endif
            @can('billing.manage')
                @unless ($invoice->isCancelled())
                    <x-button variant="ghost" icon="circle-x" data-bs-toggle="modal" data-bs-target="#cancel-invoice">Cancel invoice</x-button>
                @endunless
            @endcan
        </div>
    </div>

    <x-session-status class="mb-4" />
    <x-error-summary class="mb-4" />
    @if ($invoice->isCancelled())<div class="alert alert-warning" role="status">Cancelled: {{ $invoice->cancel_reason }}</div>@endif

    <div class="row g-4">
        <div class="col-lg-7">
            <x-card flush class="mb-4">
                <div class="table-responsive">
                    <table class="table mb-0 align-middle">
                        <thead><tr><th scope="col">Description</th><th scope="col" class="text-end">Amount</th></tr></thead>
                        <tbody>
                            @foreach ($invoice->lines as $line)
                                <tr>
                                    <td>{{ $line->label }}@if ($line->detail)<div class="small text-body-secondary">{{ $line->detail }}</div>@endif</td>
                                    <td class="text-end num">{{ Money::format($line->amount_minor) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot><tr class="fw-semibold"><td>Total</td><td class="text-end num">{{ Money::format($invoice->total_minor) }}</td></tr></tfoot>
                    </table>
                </div>
            </x-card>
            @if ($invoice->notes)<x-card title="Notes" class="mb-4"><p class="mb-0" style="white-space: pre-line">{{ $invoice->notes }}</p></x-card>@endif
        </div>

        <div class="col-lg-5">
            @if ($summary)
                <x-card title="Payment" class="mb-4">
                    <dl class="row mb-0">
                        <dt class="col-7 fw-medium text-body-secondary">Invoiced for the booking</dt><dd class="col-5 text-end num">{{ Money::format($summary['invoiced']) }}</dd>
                        <dt class="col-7 fw-medium text-body-secondary">Received</dt><dd class="col-5 text-end num">{{ Money::format($summary['received']) }}</dd>
                        <dt class="col-7 fw-semibold">{{ $summary['due'] >= 0 ? 'Balance due' : 'Paid in excess' }}</dt>
                        <dd @class(['col-5 text-end num fw-semibold mb-0', 'text-danger-emphasis' => $summary['due'] > 0])>{{ Money::format(abs($summary['due'])) }}</dd>
                    </dl>
                    @if ($invoice->due_date && $summary['due'] > 0)<p class="small text-body-secondary mt-2 mb-0">Due by {{ $invoice->due_date->format('d M Y') }}.</p>@endif
                    @can('billing.manage')
                        @if ($summary['due'] > 0 && ! $invoice->isCancelled())
                            <x-button class="mt-3" icon="banknote" data-bs-toggle="modal" data-bs-target="#record-receipt">Record payment</x-button>
                        @endif
                    @endcan
                </x-card>
                @include('receipts._list', ['receipts' => $receipts])
            @endif
            <p class="small text-body-secondary">
                Issued by {{ $invoice->issuer->name ?? '—' }} · {{ $invoice->created_at->copy()->timezone($timezone)->format('d M Y, H:i') }}
                @can('money.view') · In the books: <a href="{{ route('money.entries.show', $entry) }}">{{ $entry->number }}</a>@endcan
            </p>
        </div>
    </div>

    @can('billing.manage')
        @if ($invoice->booking && ! $invoice->isCancelled())
            @include('receipts._form', ['customer' => $customer, 'booking' => $invoice->booking, 'suggested' => $summary['due'] ?? null])
        @endif
        <x-modal id="cancel-invoice" title="Cancel this invoice?">
            <form method="POST" action="{{ route('invoices.cancel', $invoice) }}" id="cancel-invoice-form" novalidate>
                @csrf
                <x-input name="cancel_reason" label="Reason" required help="It stays on record as cancelled; its charges can be billed again." />
            </form>
            <x-slot:footer>
                <x-button variant="secondary" data-bs-dismiss="modal">Keep invoice</x-button>
                <x-button type="submit" form="cancel-invoice-form" variant="danger">Cancel invoice</x-button>
            </x-slot:footer>
        </x-modal>
    @endcan
</x-layouts::app>
