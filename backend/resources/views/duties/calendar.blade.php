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
    <x-page-header title="Calendar">
        <x-slot:description>{{ $from->format('d M') }} – {{ $from->addDays(13)->format('d M Y') }}</x-slot:description>
        <x-slot:actions>
            <x-button variant="secondary" icon="chevron-left" :href="route('calendar', ['from' => $from->subDays(14)->toDateString()])">Earlier</x-button>
            <x-button variant="secondary" :href="route('calendar')">Today</x-button>
            <x-button variant="secondary" icon="chevron-right" :href="route('calendar', ['from' => $from->addDays(14)->toDateString()])">Later</x-button>
        </x-slot:actions>
    </x-page-header>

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

    {{-- Phones: one card per day, clash days in red. Wider screens get the vehicle grid below. --}}
    @if ($vehicles->isNotEmpty())
        <div class="d-md-none">
            @foreach ($days as $day)
                @php
                    $trips = $tripsOn($day);
                    $dayDuties = $duties->flatten(1)->filter(fn ($d) => $onDay(collect([$d]), $day)->isNotEmpty());
                    $confirmed = $trips->where('status', \App\Domain\Bookings\Enums\BookingStatus::Confirmed)->count();
                    $clash = $confirmed > $fleet ? 'danger' : ($trips->count() > $fleet ? 'warning' : null);
                    $isToday = $day->toDateString() === $today;
                @endphp
                <section @class(['card mb-2', 'border-danger' => $clash === 'danger', 'border-warning' => $clash === 'warning', 'border-primary' => ! $clash && $isToday])
                    aria-labelledby="day-{{ $day->toDateString() }}">
                    <div class="card-body py-2">
                        <h2 id="day-{{ $day->toDateString() }}" class="h6 d-flex justify-content-between align-items-center gap-2 mb-1">
                            <span>{{ $day->format('D d M') }}@if ($isToday) · Today @endif</span>
                            @if ($clash === 'danger')<x-status tone="danger" icon="triangle-alert">Clash</x-status>
                            @elseif ($clash === 'warning')<x-status tone="warning" icon="hourglass">Clash if confirmed</x-status>@endif
                        </h2>
                        @if ($clash)
                            <p class="small text-body-secondary mb-1">{{ $trips->count() }} {{ Str::plural('trip', $trips->count()) }}, {{ $fleet }} {{ Str::plural('vehicle', $fleet) }}. One has to move or go to a partner.</p>
                        @endif
                        @forelse ($trips as $trip)
                            <a href="{{ route('bookings.show', $trip) }}" class="d-flex justify-content-between align-items-center gap-2 py-1 text-reset text-decoration-none border-top">
                                <span><span class="fw-medium">{{ $trip->route() }}</span><span class="d-block small text-body-secondary">{{ $trip->number }} · {{ $trip->customer->name }}</span></span>
                                <x-status :tone="$trip->status->tone()" :icon="$trip->status->icon()">{{ $trip->status->label() }}</x-status>
                            </a>
                        @empty
                            @if ($dayDuties->isEmpty())<p class="small text-body-secondary mb-0">Free. {{ $fleet }} {{ Str::plural('vehicle', $fleet) }} available.</p>@endif
                        @endforelse
                        @foreach ($dayDuties as $duty)
                            <a href="{{ route('duties.show', $duty) }}" class="d-flex justify-content-between align-items-center gap-2 py-1 small text-reset text-decoration-none border-top">
                                <span><x-icon name="bus" /> {{ $duty->vehicle->displayRegistration() }} · {{ $duty->driver->name }}</span>
                                <x-status :tone="$duty->status->tone()">{{ $duty->status->label() }}</x-status>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endforeach
            <x-button icon="circle-plus" :href="route('bookings.create')" class="w-100 mt-2">Add an enquiry</x-button>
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
