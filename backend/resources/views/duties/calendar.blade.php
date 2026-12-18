@php
    $today = app(\App\Domain\Tenancy\CurrentOrganization::class)->today()->toDateString();
    // Duties that touch a given local day.
    $onDay = fn ($duties, $day) => $duties->filter(fn ($d) => $d->planned_start_at->copy()->timezone($timezone)->toDateString() <= $day->toDateString()
        && $d->planned_end_at->copy()->timezone($timezone)->toDateString() >= $day->toDateString());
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

    <x-card flush>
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
        @endif
    </x-card>
</x-layouts::app>
