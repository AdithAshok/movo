@php
    use App\Support\Money;
    $timezone = app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone;
    $at = fn ($value) => $value?->copy()->timezone($timezone);
    $tabs = ['completed' => ['Completed', ['completed']], 'running' => ['Running', ['in_progress']], 'upcoming' => ['Coming up', ['assigned', 'accepted']]];
@endphp

<x-layouts::app title="Trips">
    <x-page-header title="Trips">
        <x-slot:description>Each trip's times, km, bills and what is left to settle with the driver.</x-slot:description>
    </x-page-header>

    @can('bookings.view')
        <nav class="m-chips" aria-label="Bookings and trips">
            <a href="{{ route('bookings.index') }}" class="m-chip"><x-icon name="book-open" /> Bookings</a>
            <a href="{{ route('trips.index') }}" class="m-chip active" aria-current="page"><x-icon name="clipboard-check" /> Trips</a>
        </nav>
    @endcan

    <form method="GET" class="mb-3" role="search">
        <input type="hidden" name="show" value="{{ $show }}">
        <label for="trip-q" class="visually-hidden">Search trips</label>
        <div class="input-group">
            <span class="input-group-text" aria-hidden="true"><x-icon name="search" /></span>
            <input type="search" id="trip-q" name="q" value="{{ $q }}" class="form-control" placeholder="Customer, place, driver or vehicle" autocomplete="off">
        </div>
    </form>
    <div class="m-chips" role="group" aria-label="Show">
        @foreach ($tabs as $key => [$label, $statuses])
            @php $n = collect($statuses)->sum(fn ($s) => (int) ($counts[$s] ?? 0)); @endphp
            <a href="{{ route('trips.index', array_filter(['show' => $key, 'q' => $q])) }}" @class(['m-chip', 'active' => $show === $key]) @if ($show === $key) aria-current="true" @endif>{{ $label }} <span class="badge rounded-pill text-bg-light">{{ $n }}</span></a>
        @endforeach
    </div>

    @if ($duties->isEmpty())
        <x-card><x-empty-state :title="$q ? 'No trips match' : 'No '.Str::lower($tabs[$show][0]).' trips'" icon="clipboard-check">
            Trips appear here once a vehicle and driver are assigned on a confirmed booking.
        </x-empty-state></x-card>
    @else
        <ul class="m-cards">
            @foreach ($duties as $duty)
                @php
                    $started = $at($duty->actual_start_at);
                    $ended = $at($duty->actual_end_at);
                    $balance = $balances[$duty->id] ?? null;
                @endphp
                <li>
                    <a href="{{ route('duties.show', $duty) }}" class="m-row-card">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div style="min-width: 0">
                                <p class="fw-semibold mb-0 text-truncate">{{ $duty->booking?->route() ?: $duty->number }}</p>
                                <p class="m-sub text-truncate">{{ $duty->booking?->customer->name }}@if ($duty->booking) · @endif{{ $duty->vehicle->displayRegistration() }} · {{ $duty->driver->name }}</p>
                            </div>
                            @if ($duty->waiting_count)
                                <span class="m-pill bg-warning-subtle text-warning-emphasis">{{ $duty->waiting_count }} to approve</span>
                            @endif
                        </div>
                        <p class="small mb-0 mt-2">
                            @if ($started)
                                <x-icon name="navigation" size="14" /> {{ $started->format('D d M, H:i') }}
                                @if ($ended) – {{ $ended->isSameDay($started) ? $ended->format('H:i') : $ended->format('D d M, H:i') }}@else · running @endif
                            @else
                                <x-icon name="calendar" size="14" /> {{ $at($duty->planned_start_at)->format('D d M, H:i') }} · {{ $duty->status->label() }}
                            @endif
                        </p>
                        <div class="d-flex flex-wrap gap-2 mt-2">
                            @if ($duty->kilometres() !== null)<span class="m-tag">{{ number_format($duty->kilometres()) }} km</span>@endif
                            @if ($duty->bills_minor)<span class="m-tag">Bills {{ Money::format((int) $duty->bills_minor) }}</span>@endif
                            @if ($balance !== null)
                                @if ($balance < 0)
                                    <span class="m-tag bg-primary-subtle text-primary-emphasis">Give driver {{ Money::format(-$balance) }}</span>
                                @elseif ($balance > 0)
                                    <span class="m-tag bg-warning-subtle text-warning-emphasis">Driver to hand over {{ Money::format($balance) }}</span>
                                @else
                                    <span class="m-tag bg-success-subtle text-success-emphasis">Driver settled</span>
                                @endif
                            @endif
                        </div>
                    </a>
                </li>
            @endforeach
        </ul>
        <div class="mt-3">{{ $duties->links() }}</div>
    @endif
</x-layouts::app>
