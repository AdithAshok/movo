@php
    use App\Domain\Telemetry\Track;
    use Carbon\CarbonImmutable;
    $all = [
        'km' => round($report->sum(fn ($r) => $r['total']['km']), 1),
        'moving' => $report->sum(fn ($r) => $r['total']['moving']),
        'km_no_duty' => round($report->sum(fn ($r) => $r['total']['km_no_duty']), 1),
        'overspeeds' => $report->sum(fn ($r) => $r['total']['overspeeds']),
    ];
    $limit = Track::speedLimit();
@endphp

<x-layouts::app title="GPS report">
    <x-report-header title="GPS report" :period="$from->format('d M Y').' to '.$to->format('d M Y')" />

    <form method="GET" class="d-flex flex-wrap align-items-end gap-2 mb-3 no-print">
        <div><x-input name="from" label="From" type="date" :value="$from->toDateString()" /></div>
        <div><x-input name="to" label="To" type="date" :value="$to->toDateString()" /></div>
        <div>
            <x-input name="vehicle" label="Vehicle" type="select">
                <option value="">All vehicles</option>
                @foreach ($vehicles as $option)<option value="{{ $option->id }}" @selected((int) $vehicleId === $option->id)>{{ $option->displayRegistration() }}</option>@endforeach
            </x-input>
        </div>
        <div class="mb-3"><x-button type="submit" variant="secondary">Show</x-button></div>
    </form>
    @if ($clamped)
        <p class="small text-warning-emphasis mt-n2 no-print">The report covers at most {{ \App\Domain\Telemetry\Http\GpsHistoryController::MAX_DAYS }} days, so it starts on {{ $from->format('d M Y') }}.</p>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3"><x-stat label="Km driven" :value="$all['km']" :display="number_format($all['km'], 1)" icon="route" /></div>
        <div class="col-6 col-md-3"><x-stat label="Driving" :value="$all['moving']" :display="Track::duration($all['moving'])" icon="navigation" /></div>
        <div class="col-6 col-md-3"><x-stat label="Km with no duty" :value="$all['km_no_duty']" :display="number_format($all['km_no_duty'], 1)" tone="warning" icon="circle-pause" /></div>
        <div class="col-6 col-md-3"><x-stat :label="'Over '.$limit.' km/h'" :value="$all['overspeeds']" :display="$all['overspeeds'].' '.Str::plural('time', $all['overspeeds'])" tone="danger" icon="triangle-alert" /></div>
    </div>

    @forelse ($report as $row)
        @php $maxKm = max(1, ...array_column($row['days'], 'km')); @endphp
        {{-- Phones: one line per day with the km bar; the rest of the day is one tap away on its route. --}}
        <section class="d-lg-none mb-4" aria-label="{{ $row['vehicle']->displayRegistration() }}">
            <h2 class="m-h2">{{ $row['vehicle']->displayRegistration() }} · {{ number_format($row['total']['km'], 1) }} km</h2>
            <ul class="m-list">
                @foreach (array_reverse($row['days'], true) as $date => $day)
                    <li>
                        <a href="{{ route('gps.history', [$row['vehicle'], 'date' => $date]) }}">
                            <span class="m-date"><small>{{ CarbonImmutable::parse($date)->format('D') }}</small><strong>{{ CarbonImmutable::parse($date)->format('j') }}</strong></span>
                            <span class="flex-grow-1" style="min-width: 0">
                                <span class="d-flex justify-content-between gap-2"><span class="fw-semibold num">{{ number_format($day['km'], 1) }} km</span><span class="m-sub mt-0">{{ $day['km'] > 0 ? Track::duration($day['moving']).' driving' : 'Not driven' }}</span></span>
                                <span class="d-block bg-primary rounded mt-1" style="height: 4px; width: {{ max(2, round($day['km'] * 100 / $maxKm)) }}%" aria-hidden="true"></span>
                                @if ($day['overspeeds'] || $day['km_no_duty'] > 0 || $day['idle'] >= 30)
                                    <span class="d-flex flex-wrap gap-1 mt-1">
                                        @if ($day['overspeeds'])<span class="m-tag bg-danger-subtle text-danger-emphasis">{{ $day['overspeeds'] }}× over {{ $limit }}</span>@endif
                                        @if ($day['km_no_duty'] > 0)<span class="m-tag bg-warning-subtle text-warning-emphasis">{{ number_format($day['km_no_duty'], 1) }} km no duty</span>@endif
                                        @if ($day['idle'] >= 30)<span class="m-tag">Idle {{ Track::duration($day['idle']) }}</span>@endif
                                    </span>
                                @endif
                            </span>
                            <x-icon name="chevron-right" class="text-body-tertiary" />
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
        <x-card :title="$row['vehicle']->displayRegistration()" flush class="mb-4 d-none d-lg-block">
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th scope="col">Day</th><th scope="col" class="text-end">Km</th><th scope="col"><span class="visually-hidden">Km bar</span></th>
                            <th scope="col" class="text-end">Driving</th><th scope="col" class="text-end">Engine on, standing</th><th scope="col" class="text-end">Parked</th>
                            <th scope="col" class="text-end">No data</th><th scope="col" class="text-end">Top speed</th><th scope="col" class="text-end">Over {{ $limit }}</th>
                            <th scope="col" class="text-end">Km with no duty</th><th scope="col">Stopped at</th><th scope="col" class="no-print"><span class="visually-hidden">Route</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach (array_reverse($row['days'], true) as $date => $day)
                            <tr>
                                <td class="text-nowrap">{{ CarbonImmutable::parse($date)->format('D, d M') }}</td>
                                <td class="text-end num fw-medium">{{ number_format($day['km'], 1) }}</td>
                                <td style="min-width: 80px" aria-hidden="true"><div class="bg-primary rounded" style="height: 6px; width: {{ round($day['km'] * 100 / $maxKm) }}%"></div></td>
                                <td class="text-end num">{{ Track::duration($day['moving']) }}</td>
                                <td class="text-end num">{{ Track::duration($day['idle']) }}</td>
                                <td class="text-end num">{{ Track::duration($day['parked']) }}</td>
                                <td class="text-end num {{ $day['no_data'] ? 'text-body-secondary' : '' }}">{{ $day['no_data'] ? Track::duration($day['no_data']) : '—' }}</td>
                                <td class="text-end num">{{ $day['max_speed'] }} km/h</td>
                                <td class="text-end num {{ $day['overspeeds'] ? 'text-danger-emphasis fw-semibold' : '' }}">{{ $day['overspeeds'] ?: '—' }}</td>
                                <td class="text-end num {{ $day['km_no_duty'] > 0 ? 'text-warning-emphasis fw-semibold' : '' }}">{{ $day['km_no_duty'] > 0 ? number_format($day['km_no_duty'], 1) : '—' }}</td>
                                <td class="small">{{ implode(', ', $row['stopped_at'][$date] ?? []) ?: '—' }}</td>
                                <td class="text-end no-print"><a href="{{ route('gps.history', [$row['vehicle'], 'date' => $date]) }}" class="text-nowrap">Route<span class="visually-hidden"> on {{ $date }}</span></a></td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="fw-semibold">
                        <tr>
                            <td>Total</td>
                            <td class="text-end num">{{ number_format($row['total']['km'], 1) }}</td><td></td>
                            <td class="text-end num">{{ Track::duration($row['total']['moving']) }}</td>
                            <td class="text-end num">{{ Track::duration($row['total']['idle']) }}</td>
                            <td class="text-end num">{{ Track::duration($row['total']['parked']) }}</td>
                            <td class="text-end num">{{ $row['total']['no_data'] ? Track::duration($row['total']['no_data']) : '—' }}</td>
                            <td class="text-end num">{{ $row['total']['max_speed'] }} km/h</td>
                            <td class="text-end num">{{ $row['total']['overspeeds'] ?: '—' }}</td>
                            <td class="text-end num">{{ $row['total']['km_no_duty'] > 0 ? number_format($row['total']['km_no_duty'], 1) : '—' }}</td>
                            <td></td><td class="no-print"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </x-card>
    @empty
        <x-card><x-empty-state title="No GPS trackers yet" icon="map-pin">Connect a vehicle's tracker on Settings → GPS tracking.</x-empty-state></x-card>
    @endforelse

    <p class="small text-body-secondary">
        Worked out from one saved position a minute. "No data" is time the tracker sent nothing while the engine may have been on, or MOVO was not checking.
        "Km with no duty" is distance driven while no duty was in progress. "Stopped at" lists named places where the vehicle stood 10 minutes or more. Times in {{ Track::timezone() }}.
    </p>
</x-layouts::app>
