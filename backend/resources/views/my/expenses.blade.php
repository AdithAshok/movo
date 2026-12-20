<x-layouts::app title="My expenses">
    <x-page-header title="My expenses" />

    @if ($running)
        <x-button icon="circle-plus" size="lg" :href="route('my.duties.show', [$running, 'add' => 'expense']).'#add-expense'" class="w-100 mb-4">Add an expense to today's duty</x-button>
    @else
        <p class="text-body-secondary">You can add a toll, fuel or parking bill while a duty is running, from the duty itself.</p>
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
                        {{ $expense->spent_on->format('D d M') }}@if ($expense->duty) · <a href="{{ route('my.duties.show', $expense->duty) }}">{{ $expense->duty->number }}</a>@endif
                        @if ($expense->description) · {{ $expense->description }}@endif
                    </div>
                    @if ($expense->reject_reason)<div class="small text-danger-emphasis mt-1">{{ $expense->reject_reason }}</div>@endif
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts::app>
