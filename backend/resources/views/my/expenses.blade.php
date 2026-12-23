<x-layouts::app title="My expenses">
    <x-page-header title="My expenses" />
    <x-session-status class="mb-3" />

    @if ($running)
        <x-button icon="circle-plus" size="lg" :href="route('my.duties.show', [$running, 'add' => 'expense']).'#add-expense'" class="w-100 mb-3">Add an expense to today's duty</x-button>
    @endif
    {{-- Diesel between trips, a wash, a puncture: not for any trip. --}}
    <details class="m-fold mb-4" id="add-bill" @if (! $running || request('add') === 'bill' || $errors->any()) open @endif>
        <summary>{{ $running ? 'A bill not for this trip?' : 'Add a bill (diesel, toll, wash, repair…)' }}</summary>
        <div class="m-fold-body">
            <p class="m-sub mt-0 mb-3">For costs outside a trip, from the last {{ \App\Domain\Operations\Http\MyDutyController::LATE_BILL_DAYS }} days. The office approves it; what you paid is repaid in your settlement.</p>
            @include('my._bill', ['action' => route('my.expenses.store'), 'day' => ['value' => now(app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone)->toDateString(),
                'min' => now(app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone)->subDays(\App\Domain\Operations\Http\MyDutyController::LATE_BILL_DAYS)->toDateString()]])
        </div>
    </details>
    @if ($recent->isNotEmpty())
        <h2 class="m-h2">Forgot a bill?</h2>
        <p class="m-sub mt-0 mb-2">Add it to a trip that ended in the last {{ \App\Domain\Operations\Http\MyDutyController::LATE_BILL_DAYS }} days.</p>
        <ul class="m-cards mb-4">
            @foreach ($recent as $duty)
                <li><a href="{{ route('my.duties.show', [$duty, 'add' => 'expense']) }}#add-expense" class="m-row-card d-flex justify-content-between align-items-center gap-2">
                    <span style="min-width: 0"><span class="d-block fw-semibold text-truncate">{{ $duty->booking?->route() ?: $duty->number }}</span>
                        <span class="m-sub d-block">Ended {{ $duty->actual_end_at->copy()->timezone(app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone)->format('D d M') }}</span></span>
                    <span class="btn btn-secondary btn-sm"><x-icon name="circle-plus" /> Add bill</span>
                </a></li>
            @endforeach
        </ul>
    @endif

    @if ($expenses->isEmpty())
        <x-card><x-empty-state title="No expenses yet" icon="receipt">Bills you send to the office will show here, with what the office decided.</x-empty-state></x-card>
    @else
        <ul class="list-group">
            @foreach ($expenses as $expense)
                <li class="list-group-item py-3">
                    <div class="d-flex justify-content-between align-items-center gap-2">
                        <span><span class="fw-medium">{{ $expense->category->label() }}</span> · <span class="num">{{ \App\Support\Money::format($expense->amount_minor) }}</span></span>
                        <x-status :tone="$expense->status->tone()" :icon="$expense->status->icon()">{{ $expense->status->label() }}</x-status>
                    </div>
                    <div class="small text-body-secondary">
                        {{ $expense->spent_on->format('D d M') }}@if ($expense->duty) · <a href="{{ route('my.duties.show', $expense->duty) }}">{{ $expense->duty->number }}</a>@else · No trip @endif
                        @if ($expense->description) · {{ $expense->description }}@endif
                    </div>
                    @if ($expense->reject_reason)<div class="small text-danger-emphasis mt-1">{{ $expense->reject_reason }}</div>@endif
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts::app>
