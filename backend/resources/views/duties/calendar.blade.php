@php
    $today = app(\App\Domain\Tenancy\CurrentOrganization::class)->today()->toDateString();
    // Duties that touch a given local day.
    $onDay = fn ($duties, $day) => $duties->filter(fn ($d) => $d->planned_start_at->copy()->timezone($timezone)->toDateString() <= $day->toDateString()
        && $d->planned_end_at->copy()->timezone($timezone)->toDateString() >= $day->toDateString());
    // Trips that touch a given local day.
    $tripsOn = fn ($day) => $bookings->filter(fn ($b) => $b->pickup_at->copy()->timezone($timezone)->toDateString() <= $day->toDateString()
        && $b->return_at->copy()->timezone($timezone)->toDateString() >= $day->toDateString());
    $fleet = $vehicles->count();
@endphp

<x-layouts::app title="Calendar">
    <div class="m-head d-md-none">
        <h1 class="m-title mt-0">Calendar</h1>
        <div class="d-flex align-items-center gap-1">
            <a href="{{ route('calendar', ['from' => $from->subDays(14)->toDateString()]) }}" class="btn btn-ghost btn-icon" aria-label="Earlier two weeks"><x-icon name="chevron-left" /></a>
            <a href="{{ route('calendar') }}" class="fw-semibold text-body-secondary text-decoration-none small">{{ $from->format('M Y') }}</a>
            <a href="{{ route('calendar', ['from' => $from->addDays(14)->toDateString()]) }}" class="btn btn-ghost btn-icon" aria-label="Later two weeks"><x-icon name="chevron-right" /></a>
        </div>
    </div>
    <div class="d-none d-md-block">
    <x-page-header title="Calendar">
        <x-slot:description>{{ $from->format('d M') }} – {{ $from->addDays(13)->format('d M Y') }}</x-slot:description>
        <x-slot:actions>
            <x-button variant="secondary" icon="chevron-left" :href="route('calendar', ['from' => $from->subDays(14)->toDateString()])">Earlier</x-button>
            <x-button variant="secondary" :href="route('calendar')">Today</x-button>
            <x-button variant="secondary" icon="chevron-right" :href="route('calendar', ['from' => $from->addDays(14)->toDateString()])">Later</x-button>
        </x-slot:actions>
    </x-page-header>
    </div>

    @if ($unassigned->isNotEmpty())
        <div class="alert alert-warning" role="status">
            <p class="fw-semibold mb-1">Confirmed bookings without a vehicle</p>
            <ul class="mb-0">
                @foreach ($unassigned as $booking)
                    <li><a href="{{ route('bookings.show', $booking) }}" class="alert-link">{{ $booking->number }}</a> · {{ $booking->customer->name }} · {{ $booking->pickup_at->copy()->timezone($timezone)->format('d M H:i') }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Phones: a week strip and one section per day, clash days in red. Wider screens get the vehicle grid below. --}}
    @if ($vehicles->isNotEmpty())
        @php
            $bs = fn (string $tone) => $tone === 'neutral' ? 'secondary' : $tone;
            $allDuties = $duties->flatten(1);
            $dutyByBooking = $allDuties->whereNotNull('booking_id')->keyBy('booking_id');
            $plan = $days->map(function ($day) use ($tripsOn, $onDay, $allDuties, $fleet) {
                $trips = $tripsOn($day);
                $confirmed = $trips->where('status', \App\Domain\Bookings\Enums\BookingStatus::Confirmed)->count();

                return [
                    'day' => $day,
                    'trips' => $trips,
                    // Duties not already shown under their trip.
                    'duties' => $onDay($allDuties, $day)->reject(fn ($d) => $d->booking_id && $trips->contains('id', $d->booking_id)),
                    'clash' => $confirmed > $fleet ? 'danger' : ($trips->count() > $fleet ? 'warning' : null),
                ];
            });
        @endphp
        <div class="d-md-none">
            <nav class="m-week mb-1" aria-label="Days">
                @foreach ($plan as $p)
                    @php $date = $p['day']->toDateString(); @endphp
                    <a href="#day-{{ $date }}" @class(['today' => $date === $today, 'clash' => $p['clash'] === 'danger', 'has-trips' => $p['trips']->isNotEmpty() || $p['duties']->isNotEmpty()])
                        @if ($date === $today) aria-current="date" @endif>
                        {{ $p['day']->format('D') }}<strong>{{ $p['day']->format('j') }}</strong><i aria-hidden="true"></i>
                        @if ($p['clash'] === 'danger')<span class="visually-hidden">clash</span>@endif
                    </a>
                @endforeach
            </nav>

            @foreach ($plan as $p)
                @php
                    $date = $p['day']->toDateString();
                    $rows = $p['trips']->map(function ($trip) use ($p, $timezone, $dutyByBooking) {
                        $start = $trip->pickup_at->copy()->timezone($timezone);
                        $end = $trip->return_at->copy()->timezone($timezone);
                        $days = (int) $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1;
                        $nth = (int) $start->copy()->startOfDay()->diffInDays($p['day']) + 1;
                        $when = $days > 1 ? "day {$nth} of {$days}" : $start->format('H:i').'–'.$end->format('H:i');
                        $duty = $dutyByBooking->get($trip->id);

                        return [$trip, $when, $duty];
                    });
                @endphp
                <h2 id="day-{{ $date }}" @class(['m-day', 'text-danger-emphasis' => $p['clash'] === 'danger', 'text-warning-emphasis' => $p['clash'] === 'warning']) style="scroll-margin-top: 72px">
                    {{ $p['day']->format('D d M') }}@if ($date === $today) · Today @endif
                    @if ($p['clash'] === 'danger') · Clash @elseif ($p['clash'] === 'warning') · Clash if confirmed @endif
                </h2>
                @if ($p['trips']->isEmpty() && $p['duties']->isEmpty())
                    <p class="m-free">Free. {{ $fleet }} {{ Str::plural('vehicle', $fleet) }} available.</p>
                @else
                    <div @class(['m-clash' => $p['clash'] !== null, 'is-warning' => $p['clash'] === 'warning'])>
                        @if ($p['clash'])
                            <p>{{ $p['trips']->count() }} trips, {{ $fleet }} {{ Str::plural('vehicle', $fleet) }}. One has to move or go to a partner.</p>
                        @endif
                        @foreach ($rows as [$trip, $when, $duty])
                            <a href="{{ route('bookings.show', $trip) }}" class="m-row">
                                <span class="m-icon-tile bg-{{ $bs($trip->status->tone()) }}-subtle text-{{ $bs($trip->status->tone()) }}-emphasis"><x-icon :name="$trip->status->icon()" /></span>
                                <span class="flex-grow-1" style="min-width: 0">
                                    <span class="d-block fw-semibold text-truncate">{{ $trip->route() }} · {{ $trip->customer->name }}</span>
                                    <span class="d-block m-sub">{{ $trip->status->label() }} · {{ $when }}@if ($duty) · {{ $duty->vehicle->displayRegistration() }}, {{ Str::before($duty->driver->name, ' ') }}@endif</span>
                                </span>
                                @if ($p['clash'] && $trip->status->value !== 'confirmed')<span class="small fw-semibold text-primary">Postpone</span>@endif
                            </a>
                        @endforeach
                        @foreach ($p['duties'] as $duty)
                            <a href="{{ route('duties.show', $duty) }}" class="m-row">
                                <span class="m-icon-tile bg-{{ $bs($duty->status->tone()) }}-subtle text-{{ $bs($duty->status->tone()) }}-emphasis"><x-icon name="bus" /></span>
                                <span class="flex-grow-1" style="min-width: 0">
                                    <span class="d-block fw-semibold text-truncate">{{ $duty->vehicle->displayRegistration() }} · {{ $duty->driver->name }}</span>
                                    <span class="d-block m-sub">{{ $duty->status->label() }}@if ($duty->booking) · {{ $duty->booking->number }}@endif</span>
                                </span>
                            </a>
                        @endforeach
                    </div>
                @endif
            @endforeach
            <a href="{{ route('bookings.create') }}" class="m-fab btn btn-primary"><x-icon name="plus" size="20" /> Enquiry</a>
            <div style="height: 64px" aria-hidden="true"></div>{{-- room for the Enquiry button over the last day --}}
        </div>
    @endif

    <x-card flush @class(['d-none d-md-block' => $vehicles->isNotEmpty()])>
        @if ($vehicles->isEmpty())
            <x-empty-state title="No active vehicles" icon="bus">Add a vehicle to plan its trips here.</x-empty-state>
        @else
            <div class="table-responsive">
                <table class="table table-bordered align-top mb-0 calendar">
                    <thead>
                        <tr>
                            <th scope="col" style="min-width: 120px">Vehicle</th>
                            @foreach ($days as $day)
                                <th scope="col" @class(['text-center small', 'bg-primary-subtle' => $day->toDateString() === $today]) style="min-width: 64px">
                                    {{ $day->format('D') }}<div class="fw-normal">{{ $day->format('d M') }}</div>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @if ($bookings->isNotEmpty())
                            <tr>
                                <th scope="row" class="text-nowrap">Trips<div class="small text-body-secondary fw-normal">Bookings and enquiries</div></th>
                                @foreach ($days as $day)
                                    @php
                                        $trips = $tripsOn($day);
                                        // Red: more confirmed trips than vehicles. Yellow: enquiries would push it over.
                                        $clash = $trips->where('status', \App\Domain\Bookings\Enums\BookingStatus::Confirmed)->count() > $fleet ? 'danger' : ($trips->count() > $fleet ? 'warning' : null);
                                    @endphp
                                    <td @class(['small p-1', 'bg-danger-subtle' => $clash === 'danger', 'bg-warning-subtle' => $clash === 'warning'])
                                        @if ($clash) title="More trips than vehicles on this day. Check the times." @endif>
                                        @if ($clash)<span class="visually-hidden">Clash: more trips than vehicles.</span>@endif
                                        @foreach ($trips as $trip)
                                            <a href="{{ route('bookings.show', $trip) }}" class="d-block text-decoration-none mb-1">
                                                <x-status :tone="$trip->status->tone()" :icon="$trip->status->icon()" class="text-wrap"
                                                    title="{{ $trip->number }} · {{ $trip->status->label() }}{{ $trip->schedule_change ? ' · '.ucfirst($trip->schedule_change) : '' }} · {{ $trip->customer->name }}">{{ \Illuminate\Support\Str::afterLast($trip->number, '/') }} {{ \Illuminate\Support\Str::before($trip->customer->name, ' ') }}</x-status>
                                            </a>
                                        @endforeach
                                    </td>
                                @endforeach
                            </tr>
                        @endif
                        @foreach ($vehicles as $vehicle)
                            <tr>
                                <th scope="row" class="text-nowrap"><a href="{{ route('vehicles.show', $vehicle) }}">{{ $vehicle->displayRegistration() }}</a><div class="small text-body-secondary fw-normal">{{ $vehicle->model }}</div></th>
                                @foreach ($days as $day)
                                    <td class="small p-1">
                                        @foreach ($onDay($duties->get($vehicle->id, collect()), $day) as $duty)
                                            <a href="{{ route('duties.show', $duty) }}" class="d-block text-decoration-none mb-1">
                                                <x-status :tone="$duty->status->tone()" class="text-wrap" title="{{ $duty->number }} · {{ $duty->driver->name }}">{{ $duty->booking?->number ? \Illuminate\Support\Str::afterLast($duty->booking->number, '/') : $duty->number }} {{ \Illuminate\Support\Str::before($duty->driver->name, ' ') }}</x-status>
                                            </a>
                                        @endforeach
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($bookings->isNotEmpty())
                <p class="small text-body-secondary px-3 py-2 mb-0">
                    Trips row: every enquiry, quote and confirmed booking. A <span class="bg-danger-subtle px-1">red day</span> has more confirmed trips than vehicles;
                    a <span class="bg-warning-subtle px-1">yellow day</span> would have, if the enquiries are confirmed. Hover a trip for its status.
                </p>
            @endif
        @endif
    </x-card>
</x-layouts::app>
