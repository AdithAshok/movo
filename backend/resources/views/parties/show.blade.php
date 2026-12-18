@php
    use App\Domain\Identity\Phone;
    $details = [
        'Kind' => \App\Domain\Parties\Models\Party::KINDS[$party->kind] ?? $party->kind,
        'Contact person' => $party->contact_person,
        'Mobile' => $party->phone ? Phone::display($party->phone) : null,
        'Email' => $party->email,
        'Address' => $party->address,
        'GSTIN' => $party->gstin,
        'State' => $party->stateName(),
    ];
@endphp

<x-layouts::app :title="$party->name">
    <div class="page-header">
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <h1>{{ $party->name }}</h1>
                @if ($party->archived_at)
                    <x-status icon="archive">Archived</x-status>
                @else
                    <x-status :tone="$party->is_customer ? 'primary' : 'info'" :icon="$party->is_customer ? 'user' : 'truck'">{{ $party->roleLabel() }}</x-status>
                @endif
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @can('money.view')
                <x-button variant="secondary" icon="file-text" :href="route('money.statement', $party)">Statement</x-button>
            @endcan
            @can('parties.manage')
                <x-button variant="secondary" icon="pencil" :href="route('parties.edit', $party)">Edit</x-button>
                @if ($party->archived_at)
                    <form method="POST" action="{{ route('parties.restore', $party) }}">@csrf<x-button type="submit" variant="secondary" icon="archive-restore">Restore</x-button></form>
                @else
                    <form method="POST" action="{{ route('parties.archive', $party) }}">@csrf<x-button type="submit" variant="ghost" icon="archive">Archive</x-button></form>
                @endif
            @endcan
        </div>
    </div>

    <x-session-status class="mb-4" />
    <x-error-summary class="mb-4" />

    <div class="row g-4">
        <div class="col-lg-7">
            <x-card title="Details">
                <dl class="row mb-0">
                    @foreach ($details as $label => $value)
                        <dt class="col-sm-4 fw-medium text-body-secondary">{{ $label }}</dt>
                        <dd class="col-sm-8" style="white-space: pre-line">{{ $value ?? '—' }}</dd>
                    @endforeach
                </dl>
                @if ($party->notes)<hr><p class="mb-0" style="white-space: pre-line">{{ $party->notes }}</p>@endif
            </x-card>
        </div>
        <div class="col-lg-5">
            @can('billing.view')
                @if ($party->is_customer)
                    @php
                        $balance = \App\Domain\Billing\Billing::customerBalance($party);
                        $invoices = \App\Domain\Billing\Models\Invoice::where('party_id', $party->id)->latest('invoice_date')->latest('id')->limit(10)->get();
                        $receipts = \App\Domain\Billing\Models\Receipt::with(['account', 'collector'])->where('party_id', $party->id)->latest('received_on')->latest('id')->limit(10)->get();
                    @endphp
                    <x-card title="Account" class="mb-4">
                        <div class="d-flex justify-content-between align-items-baseline">
                            <span class="text-body-secondary">{{ $balance > 0 ? 'Owes you' : ($balance < 0 ? 'Paid in advance' : 'Settled') }}</span>
                            <span @class(['h3 mb-0 num', 'text-danger-emphasis' => $balance > 0])>{{ \App\Support\Money::format(abs($balance)) }}</span>
                        </div>
                        @if ($invoices->isNotEmpty())
                            <ul class="list-unstyled mt-3 mb-0">
                                @foreach ($invoices as $invoice)
                                    <li class="d-flex justify-content-between gap-2 py-1">
                                        <a href="{{ route('invoices.show', $invoice) }}" @class(['text-decoration-line-through' => $invoice->isCancelled()])>{{ $invoice->number }}</a>
                                        <span class="small text-body-secondary">{{ $invoice->invoice_date->format('d M Y') }} · <span class="num">{{ \App\Support\Money::format($invoice->total_minor) }}</span></span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        @can('billing.manage')
                            <x-button class="mt-3" size="sm" variant="secondary" icon="banknote" data-bs-toggle="modal" data-bs-target="#record-receipt">Record payment</x-button>
                        @endcan
                    </x-card>
                    @include('receipts._list', ['receipts' => $receipts])
                    @can('billing.manage')
                        @include('receipts._form', ['customer' => $party])
                    @endcan
                @endif
            @endcan
            @can('activity.view')
                <x-card title="History"><x-audit-trail :subject="$party" /></x-card>
            @endcan
        </div>
    </div>
</x-layouts::app>
