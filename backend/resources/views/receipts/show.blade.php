@php
    use App\Domain\Billing\Models\Receipt;
    use App\Support\Money;
    $timezone = app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone;
@endphp

<x-layouts::app :title="$receipt->number">
    <div class="page-header">
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <h1>{{ $receipt->number }} · {{ Money::format($receipt->amount_minor) }}</h1>
                @if ($receipt->isCancelled())<x-status tone="neutral" icon="circle-x">Cancelled</x-status>@else<x-status tone="success" icon="circle-check">Received</x-status>@endif
            </div>
            <p class="text-body-secondary mb-0 mt-1">{{ $receipt->received_on->format('d M Y') }} · {{ $receipt->customer->name }}</p>
        </div>
        @can('billing.manage')
            @unless ($receipt->isCancelled())
                <x-button variant="ghost" icon="circle-x" data-bs-toggle="modal" data-bs-target="#cancel-receipt">Cancel receipt</x-button>
            @endunless
        @endcan
    </div>

    <x-session-status class="mb-4" />
    <x-error-summary class="mb-4" />
    @if ($receipt->isCancelled())<div class="alert alert-warning" role="status">Cancelled: {{ $receipt->cancel_reason }}</div>@endif

    <x-card style="max-width: 720px">
        <dl class="row mb-0">
            <dt class="col-sm-4 fw-medium text-body-secondary">From</dt>
            <dd class="col-sm-8">@can('parties.view')<a href="{{ route('parties.show', $receipt->customer) }}">{{ $receipt->customer->name }}</a>@else{{ $receipt->customer->name }}@endcan</dd>
            @if ($receipt->booking)<dt class="col-sm-4 fw-medium text-body-secondary">For</dt><dd class="col-sm-8"><a href="{{ route('bookings.show', $receipt->booking) }}">{{ $receipt->booking->number }}</a></dd>@endif
            <dt class="col-sm-4 fw-medium text-body-secondary">How</dt><dd class="col-sm-8">{{ Receipt::METHODS[$receipt->method] ?? $receipt->method }}@if ($receipt->reference) · {{ $receipt->reference }}@endif</dd>
            <dt class="col-sm-4 fw-medium text-body-secondary">Where it is</dt><dd class="col-sm-8">{{ $receipt->heldBy() }}</dd>
            @if ($receipt->notes)<dt class="col-sm-4 fw-medium text-body-secondary">Notes</dt><dd class="col-sm-8">{{ $receipt->notes }}</dd>@endif
            <dt class="col-sm-4 fw-medium text-body-secondary">Recorded by</dt><dd class="col-sm-8">{{ $receipt->recorder->name ?? '—' }} · {{ $receipt->created_at->copy()->timezone($timezone)->format('d M Y, H:i') }}</dd>
            @can('money.view')<dt class="col-sm-4 fw-medium text-body-secondary">In the books</dt><dd class="col-sm-8 mb-0"><a href="{{ route('money.entries.show', $entry) }}">{{ $entry->number }}</a></dd>@endcan
        </dl>
    </x-card>

    @can('billing.manage')
        <x-modal id="cancel-receipt" title="Cancel this receipt?">
            <form method="POST" action="{{ route('receipts.cancel', $receipt) }}" id="cancel-receipt-form" novalidate>
                @csrf
                <x-input name="cancel_reason" label="Reason" required help="e.g. Cheque bounced, entered twice." />
            </form>
            <x-slot:footer>
                <x-button variant="secondary" data-bs-dismiss="modal">Keep receipt</x-button>
                <x-button type="submit" form="cancel-receipt-form" variant="danger">Cancel receipt</x-button>
            </x-slot:footer>
        </x-modal>
    @endcan
</x-layouts::app>
