@php use App\Support\Money; @endphp
<x-layouts::app title="Income">
    <x-page-header title="Income">
        <x-slot:description>Money that came in without an invoice: commission, hire to another operator, a cash trip. Invoices and their payments are under Billing.</x-slot:description>
        <x-slot:actions>
            <x-button variant="secondary" icon="tags" :href="route('money.categories')">Categories</x-button>
            @can('money.manage')<x-button icon="plus" :href="route('money.incomes.create')">Record income</x-button>@endcan
        </x-slot:actions>
    </x-page-header>
    <x-session-status class="mb-3" />

    @if ($incomes->isEmpty())
        <x-card><x-empty-state title="No income recorded yet" icon="banknote">Record a hotel's commission, a vehicle hired out, or a cash trip with no invoice. It goes into the books at once.</x-empty-state></x-card>
    @else
        <ul class="m-cards">
            @foreach ($incomes as $income)
                <li class="m-row-card">
                    <div class="d-flex justify-content-between gap-2">
                        <span @class(['fw-semibold', 'text-decoration-line-through text-body-tertiary' => $income->voided_at])>{{ $income->categoryName() }}</span>
                        <span class="fw-semibold num">{{ Money::format($income->amount_minor) }}</span>
                    </div>
                    <p class="m-sub mb-0">
                        {{ $income->received_on->format('D d M Y') }} · into {{ $income->account->name }}
                        @if ($income->party) · from {{ $income->party->name }}@endif
                        @if ($income->vehicle) · {{ $income->vehicle->displayRegistration() }}@endif
                        @if ($income->duty) · {{ $income->duty->number }}@endif
                        @if ($income->description) · {{ $income->description }}@endif
                    </p>
                    <div class="d-flex flex-wrap gap-2 mt-2">
                        @if ($income->voided_at)<x-status tone="neutral" icon="undo-2">Removed {{ $income->voided_at->format('d M') }}</x-status>@endif
                        @if ($income->receipt_path)<a href="{{ route('money.incomes.receipt', $income) }}" target="_blank" rel="noopener" class="btn btn-ghost btn-sm"><x-icon name="image" /> Receipt</a>@endif
                        @can('money.manage')
                            @unless ($income->voided_at)
                                <form method="POST" action="{{ route('money.incomes.void', $income) }}" onsubmit="return confirm('Remove this income? Its entry in the books is reversed.')">@csrf
                                    <x-button type="submit" variant="ghost" size="sm" icon="undo-2">Remove</x-button>
                                </form>
                            @endunless
                        @endcan
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="mt-3">{{ $incomes->links() }}</div>
    @endif
</x-layouts::app>
