@php
    use App\Domain\Operations\Enums\DutyStatus;
    $timezone = app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone;
    $when = fn ($d) => $d->planned_start_at->copy()->timezone($timezone)->format('D d M, H:i');
@endphp

<x-layouts::app title="My duties">
    <x-page-header :title="'Hello, '.\Illuminate\Support\Str::before($driver->name, ' ')" />
    <x-session-status class="mb-3" />

    @if ($current)
        <a href="{{ route('my.duties.show', $current) }}" class="card text-reset text-decoration-none mb-4 border-primary">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                    <span class="small text-body-secondary">{{ $current->status === DutyStatus::InProgress ? 'On duty now' : 'Next duty' }}</span>
                    <x-status :tone="$current->status->tone()" :icon="$current->status->icon()">{{ $current->status->label() }}</x-status>
                </div>
                <div class="h3 mb-1">{{ $when($current) }}</div>
                <div>{{ $current->booking?->route() ?? $current->number }}</div>
                <div class="small text-body-secondary mt-1">{{ $current->vehicle->displayRegistration() }}@if ($current->booking) · {{ $current->booking->customer->name }}@endif</div>
                <div class="btn btn-primary btn-lg w-100 mt-3">
                    {{ match ($current->status) { DutyStatus::Assigned => 'Open and accept', DutyStatus::Accepted => 'Open and start', default => 'Open and end' } }}
                </div>
            </div>
        </a>
    @else
        <x-card class="mb-4">
            <x-empty-state title="No duties assigned" icon="calendar">New duties from the office will appear here.</x-empty-state>
        </x-card>
    @endif

    @if ($upcoming->count() > 1)
        <h2 class="h4">Coming up</h2>
        <div class="list-group mb-4">
            @foreach ($upcoming->reject(fn ($d) => $d->is($current)) as $duty)
                <a href="{{ route('my.duties.show', $duty) }}" class="list-group-item list-group-item-action py-3">
                    <div class="d-flex justify-content-between gap-2">
                        <span class="fw-medium">{{ $when($duty) }}</span>
                        <x-status :tone="$duty->status->tone()">{{ $duty->status->label() }}</x-status>
                    </div>
                    <div class="small text-body-secondary">{{ $duty->booking?->route() }} · {{ $duty->vehicle->displayRegistration() }}</div>
                </a>
            @endforeach
        </div>
    @endif

    @if ($statement->isNotEmpty())
        <h2 class="h4">Your account</h2>
        <x-card class="mb-4">
            <div class="d-flex justify-content-between align-items-baseline mb-2">
                <span class="text-body-secondary">{{ $balance < 0 ? 'The office owes you' : ($balance > 0 ? 'You hold office money' : 'All settled') }}</span>
                <span class="h3 mb-0 num">{{ \App\Support\Money::format(abs($balance)) }}</span>
            </div>
            <ul class="list-unstyled small mb-0">
                @foreach ($statement as $line)
                    <li class="d-flex justify-content-between gap-2 py-1 border-top">
                        <span>{{ \Illuminate\Support\Carbon::parse($line->entry_date)->format('d M') }} · {{ $line->narration }}</span>
                        <span class="num text-nowrap">{{ $line->credit_minor ? '+'.\App\Support\Money::format($line->credit_minor) : '−'.\App\Support\Money::format($line->debit_minor) }}</span>
                    </li>
                @endforeach
            </ul>
        </x-card>
    @endif

    @if ($recent->isNotEmpty())
        <h2 class="h4">Recently finished</h2>
        <div class="list-group">
            @foreach ($recent as $duty)
                <a href="{{ route('my.duties.show', $duty) }}" class="list-group-item list-group-item-action">
                    <span class="fw-medium">{{ $when($duty) }}</span>
                    <div class="small text-body-secondary">{{ $duty->booking?->route() }}</div>
                </a>
            @endforeach
        </div>
    @endif

    <x-button variant="secondary" icon="circle-plus" :href="route('bookings.create')" class="w-100 mt-4">A customer asked for a trip? Add an enquiry</x-button>
</x-layouts::app>
