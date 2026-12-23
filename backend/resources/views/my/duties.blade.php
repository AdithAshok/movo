@php
    use App\Domain\Operations\Enums\DutyStatus;
    $timezone = app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone;
    $when = fn ($d) => $d->planned_start_at->copy()->timezone($timezone)->format('D d M, H:i');
@endphp

<x-layouts::app title="My duties">
    @php
        $hour = now($timezone)->hour;
        $at = fn ($value) => $value?->copy()->timezone($timezone)->format('D d M, H:i');
    @endphp
    <div class="m-head">
        <div>
            <p class="m-eyebrow">{{ $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening') }}, {{ Str::before($driver->name, ' ') }}</p>
            <h1 class="m-title">{{ ! $current ? 'My duties' : ($current->status === DutyStatus::InProgress ? 'On duty' : ($current->planned_start_at->copy()->timezone($timezone)->isToday() ? "Today's duty" : 'Next duty')) }}</h1>
        </div>
    </div>
    <x-session-status class="mb-3" />
    @include('partials.push', ['why' => 'Know about a new duty the moment the office assigns it, even when MOVO is closed.'])

    @if ($current)
        @include('my._trip', ['duty' => $current])
        <a href="{{ route('my.duties.show', $current) }}" class="btn btn-primary w-100 m-big mb-4">
            <x-icon :name="$current->status === DutyStatus::InProgress ? 'circle-check' : 'navigation'" size="22" />
            {{ match ($current->status) { DutyStatus::Assigned => 'Open and accept', DutyStatus::Accepted => 'Open and start', default => 'Open and end' } }}
        </a>
    @else
        <p class="m-free mb-4">No duties assigned. New duties from the office will appear here.</p>
    @endif

    @if ($upcoming->count() > 1)
        <h2 class="m-h2">Coming up</h2>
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
        <h2 class="m-h2">Your account</h2>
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
        <h2 class="m-h2">Recently finished</h2>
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
