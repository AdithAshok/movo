@php
    use App\Domain\Expenses\Models\Expense;
    use App\Domain\Ledger\Models\Account;
    use App\Support\Money;
    $timezone = app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone;
    $source = $entry->source_type ? $entry->source : null;
@endphp

<x-layouts::app :title="$entry->number">
    <div class="page-header">
        <div>
            <h1>{{ $entry->number }}</h1>
            <p class="text-body-secondary mb-0 mt-1">{{ $entry->entry_date->format('d M Y') }} · {{ $entry->narration }}</p>
        </div>
        @if (auth()->user()->can('money.manage') && \App\Domain\Ledger\Http\JournalController::reversible($entry))
            <x-button variant="secondary" icon="undo-2" data-bs-toggle="modal" data-bs-target="#reverse-entry">Reverse</x-button>
        @endif
    </div>

    <x-session-status class="mb-4" />

    @if (auth()->user()->can('money.manage') && \App\Domain\Ledger\Http\JournalController::reversible($entry))
        <x-modal id="reverse-entry" title="Reverse {{ $entry->number }}?">
            <p class="mb-0">MOVO posts the mirror image of this entry, dated today, so it no longer counts. Both stay in the books. A reversal cannot be undone; post a new entry instead.</p>
            <form method="POST" action="{{ route('money.entries.reverse', $entry) }}" id="reverse-form">@csrf</form>
            <x-slot:footer>
                <x-button variant="secondary" data-bs-dismiss="modal">Cancel</x-button>
                <x-button type="submit" form="reverse-form" variant="danger">Reverse entry</x-button>
            </x-slot:footer>
        </x-modal>
    @endif

    @if ($entry->reversalOf)
        <div class="alert alert-info" role="status">This entry reverses <a href="{{ route('money.entries.show', $entry->reversalOf) }}">{{ $entry->reversalOf->number }}</a>.</div>
    @elseif ($entry->reversedBy)
        <div class="alert alert-warning" role="status">Reversed by <a href="{{ route('money.entries.show', $entry->reversedBy) }}">{{ $entry->reversedBy->number }}</a>; it no longer counts.</div>
    @endif

    <x-card flush class="mb-4">
        <div class="table-responsive">
            <table class="table mb-0 align-middle">
                <thead><tr><th scope="col">Account</th><th scope="col">For</th><th scope="col" class="text-end">Debit</th><th scope="col" class="text-end">Credit</th></tr></thead>
                <tbody>
                    @foreach ($entry->lines as $line)
                        <tr>
                            <td><a href="{{ route('money.accounts.show', $line->account) }}">{{ $line->account->name }}</a>@if ($line->memo)<div class="small text-body-secondary">{{ $line->memo }}</div>@endif</td>
                            <td class="small">{{ collect([$line->vehicle?->displayRegistration(), $line->duty?->number, $line->driver?->name, $line->party?->name, $line->booking?->number])->filter()->implode(' · ') ?: '—' }}</td>
                            <td class="text-end num">{{ $line->debit_minor ? Money::format($line->debit_minor) : '' }}</td>
                            <td class="text-end num">{{ $line->credit_minor ? Money::format($line->credit_minor) : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="fw-semibold"><td colspan="2">Total</td><td class="text-end num">{{ Money::format($entry->lines->sum('debit_minor')) }}</td><td class="text-end num">{{ Money::format($entry->lines->sum('credit_minor')) }}</td></tr></tfoot>
            </table>
        </div>
    </x-card>

    <dl class="row">
        <dt class="col-sm-3 fw-medium text-body-secondary">Recorded by</dt>
        <dd class="col-sm-9">{{ $entry->poster->name ?? 'MOVO' }} · {{ $entry->created_at?->copy()->timezone($timezone)->format('d M Y, H:i') }}</dd>
        @if ($source instanceof Expense)
            <dt class="col-sm-3 fw-medium text-body-secondary">From</dt><dd class="col-sm-9"><a href="{{ route('expenses.show', $source) }}">Expense: {{ $source->auditName() }}</a></dd>
        @elseif ($source instanceof \App\Domain\Fleet\Models\Vehicle)
            <dt class="col-sm-3 fw-medium text-body-secondary">From</dt><dd class="col-sm-9"><a href="{{ route('vehicles.show', $source) }}">{{ $source->displayRegistration() }}</a> (cost, loan or depreciation)</dd>
        @elseif ($source instanceof Account)
            <dt class="col-sm-3 fw-medium text-body-secondary">From</dt><dd class="col-sm-9">Opening balance of <a href="{{ route('money.accounts.show', $source) }}">{{ $source->name }}</a></dd>
        @endif
    </dl>
</x-layouts::app>
