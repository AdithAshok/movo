@php
    use App\Domain\Telemetry\Track;
    $t = $track['totals'];
    $today = app(App\Domain\Tenancy\CurrentOrganization::class)->today()->toDateString();
    $time = fn ($at) => $at->format('g:i a');
    // A named place shows its name (named on GPS analytics), else a map link.
    $place = fn (array $fix) => (($named = \App\Domain\Telemetry\Places::at($places, $fix['lat'], $fix['lng'])) ? '<span class="fw-medium">'.e($named->name).'</span> · ' : '')
        .'<a href="'.e(Track::mapUrl($fix)).'" target="_blank" rel="noopener">Map</a>';
    $mapData = [
        'points' => $track['points'],
        'playback' => $track['playback'],
        'stops' => array_map(fn ($s) => ['lat' => $s['place']['lat'], 'lng' => $s['place']['lng'],
            'label' => 'Stopped '.$time($s['from']).' to '.$time($s['to']).' ('.Track::duration($s['minutes']).')'], $track['stops']),
        'overspeeds' => array_map(fn ($o) => ['lat' => $o['place']['lat'], 'lng' => $o['place']['lng'],
            'label' => $o['speed'].' km/h at '.$time($o['from'])], $track['overspeeds']),
    ];
    $timeline = collect($track['trips'])->map(fn ($r) => [...$r, 'kind' => 'trip'])
        ->concat(collect($track['stops'])->map(fn ($r) => [...$r, 'kind' => 'stop']))
        ->sortBy(fn ($r) => $r['from']->getTimestamp())->values();
@endphp

<x-layouts::app title="Route history">
    <x-page-header :title="'Route history · '.$vehicle->displayRegistration()">
        <x-slot:description>{{ $date->format('l, d M Y') }}@if ($isToday) · so far today @endif</x-slot:description>
        <x-slot:actions>
            @if ($track['points'] !== [])<x-button variant="secondary" icon="download" :href="route('gps.history.csv', [$vehicle, 'date' => $date->toDateString()])">Download (CSV)</x-button>@endif
            <x-button variant="secondary" icon="chart-column" :href="route('gps.report', ['vehicle' => $vehicle->id])">GPS report</x-button>
        </x-slot:actions>
    </x-page-header>

    <form method="GET" action="{{ route('gps.history', $vehicle) }}" class="d-flex flex-wrap align-items-end gap-2 mb-3">
        <div>
            <x-input name="vehicle" label="Vehicle" type="select">
                @foreach ($vehicles as $option)<option value="{{ $option->id }}" @selected($option->id === $vehicle->id)>{{ $option->displayRegistration() }}</option>@endforeach
            </x-input>
        </div>
        <div><x-input name="date" label="Day" type="date" :value="$date->toDateString()" :max="$today" /></div>
        <div class="mb-3 d-flex gap-2">
            <x-button type="submit" variant="secondary">Show</x-button>
            <x-button variant="ghost" icon="chevron-left" :href="route('gps.history', [$vehicle, 'date' => $date->subDay()->toDateString()])" aria-label="Previous day" />
            @unless ($isToday)
                <x-button variant="ghost" icon="chevron-right" :href="route('gps.history', [$vehicle, 'date' => $date->addDay()->toDateString()])" aria-label="Next day" />
            @endunless
        </div>
    </form>

    {{-- Phones: the day in one line of figures; the six tiles are for the desk. --}}
    <div class="d-lg-none d-flex flex-wrap gap-2 mb-3">
        <span class="m-tag fs-6">{{ number_format($t['km'], 1) }} km</span>
        <span class="m-tag fs-6">{{ Track::duration($t['moving']) }} driving</span>
        <span class="m-tag fs-6">Top {{ $t['max_speed'] }} km/h</span>
        @if ($t['overspeeds'])<span class="m-tag fs-6 bg-danger-subtle text-danger-emphasis">{{ $t['overspeeds'] }}× over {{ $t['speed_limit'] }}</span>@endif
        @if ($t['idle'] >= 15)<span class="m-tag fs-6">Idle {{ Track::duration($t['idle']) }}</span>@endif
        @if ($t['km_no_duty'] > 0)<span class="m-tag fs-6 bg-warning-subtle text-warning-emphasis">{{ number_format($t['km_no_duty'], 1) }} km no duty</span>@endif
    </div>
    <div class="row g-3 mb-4 d-none d-lg-flex">
        <div class="col-6 col-md-4 col-xl-2"><x-stat label="Km driven" :value="$t['km']" :display="number_format($t['km'], 1)" icon="route" /></div>
        <div class="col-6 col-md-4 col-xl-2"><x-stat label="Driving" :value="$t['moving']" :display="Track::duration($t['moving'])" icon="navigation" /></div>
        <div class="col-6 col-md-4 col-xl-2"><x-stat label="Engine on, standing" :value="$t['idle']" :display="Track::duration($t['idle'])" icon="timer" /></div>
        <div class="col-6 col-md-4 col-xl-2"><x-stat label="Top speed" :value="$t['max_speed']" :display="$t['max_speed'].' km/h'" icon="gauge" /></div>
        <div class="col-6 col-md-4 col-xl-2"><x-stat :label="'Over '.$t['speed_limit'].' km/h'" :value="$t['overspeeds']" :display="$t['overspeeds'].' '.Str::plural('time', $t['overspeeds'])" tone="danger" icon="triangle-alert" /></div>
        <div class="col-6 col-md-4 col-xl-2"><x-stat label="Km with no duty" :value="$t['km_no_duty']" :display="number_format($t['km_no_duty'], 1)" tone="warning" icon="circle-pause" /></div>
    </div>

    @if ($track['points'] === [])
        <x-card>
            <x-empty-state title="No positions saved for this day" icon="map-pin">
                MOVO saves a position every minute while the GPS check runs. History starts from when the tracker was connected.
            </x-empty-state>
        </x-card>
    @else
        <x-card flush class="mb-4" data-playback-box>
            <div data-route-map="{{ json_encode($mapData) }}" style="height: min(60vh, 480px); min-height: 320px" class="rounded-top" role="region" aria-label="Map of the route. The same trips and stops are listed below."></div>
            {{-- Playback: shown by route-map.js once the map is ready. --}}
            <div class="playback" data-playback data-timezone="{{ Track::timezone() }}" hidden>
                <button type="button" class="btn btn-primary" data-play aria-pressed="false"><x-icon name="play" /> <span data-label>Play</span></button>
                <input type="range" min="0" max="1" step="any" value="0" data-scrub aria-label="Where in the day">
                <label class="d-flex align-items-center gap-2 small">Speed
                    <select class="form-select form-select-sm" data-rate style="width: auto">
                        <option value="1">Slow</option>
                        <option value="4" selected>Normal</option>
                        <option value="12">Fast</option>
                        <option value="40">Very fast</option>
                    </select>
                </label>
                <output data-readout aria-live="off"></output>
            </div>
        </x-card>

        {{-- Phones: the day as a timeline, drive and stop one under the other. --}}
        <section class="d-lg-none mb-4" aria-labelledby="timeline-title">
            <h2 id="timeline-title" class="m-h2">Trips and stops</h2>
            @if ($timeline->isEmpty())
                <p class="m-free">No trips this day.</p>
            @else
                <ul class="m-list">
                    @foreach ($timeline as $row)
                        <li class="d-flex gap-3 px-3 py-2">
                            <span class="m-icon-tile {{ $row['kind'] === 'trip' ? 'bg-success-subtle text-success-emphasis' : 'bg-body-tertiary text-body-secondary' }}" aria-hidden="true"><x-icon :name="$row['kind'] === 'trip' ? 'navigation' : 'square-parking'" size="18" /></span>
                            <span class="flex-grow-1" style="min-width: 0">
                                <span class="d-flex justify-content-between gap-2">
                                    <span class="fw-semibold">{{ $row['kind'] === 'trip' ? number_format($row['km'], 1).' km drive' : 'Stopped '.Track::duration($row['minutes']) }}</span>
                                    <span class="m-sub mt-0 num text-nowrap">{{ $time($row['from']) }} – {{ $time($row['to']) }}</span>
                                </span>
                                @if ($row['kind'] === 'trip')
                                    <span class="m-sub d-block">{{ Track::duration($row['minutes']) }} · top {{ $row['max_speed'] }} km/h · @if ($row['duty']){{ $row['duty'] }}@else<span class="text-warning-emphasis">no duty</span>@endif</span>
                                @else
                                    <span class="m-sub d-block">{!! $place($row['place']) !!}@if ($row['idle_minutes']) · engine on {{ Track::duration($row['idle_minutes']) }}@endif</span>
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
        <x-card title="Trips and stops" flush class="mb-4 d-none d-lg-block">
            @if ($timeline->isEmpty())
                <p class="p-3 mb-0 text-body-secondary">No trips this day.</p>
            @else
                <div class="table-responsive">
                    <table class="table mb-0 align-middle">
                        <thead><tr><th scope="col">Time</th><th scope="col">What</th><th scope="col">Details</th><th scope="col">Place</th></tr></thead>
                        <tbody>
                            @foreach ($timeline as $row)
                                <tr>
                                    <td class="text-nowrap num">{{ $time($row['from']) }} – {{ $time($row['to']) }}</td>
                                    @if ($row['kind'] === 'trip')
                                        <td><x-status tone="success" icon="navigation">Drive</x-status></td>
                                        <td>
                                            <span class="num">{{ number_format($row['km'], 1) }} km · {{ Track::duration($row['minutes']) }} · top {{ $row['max_speed'] }} km/h</span>
                                            <div class="small">@if ($row['duty'])Duty {{ $row['duty'] }}@else<span class="text-warning-emphasis">No duty running</span>@endif</div>
                                        </td>
                                        <td class="text-nowrap">From {!! $place($row['start']) !!} to {!! $place($row['end']) !!}</td>
                                    @else
                                        <td><x-status icon="square-parking">Stop</x-status></td>
                                        <td>
                                            <span class="num">{{ Track::duration($row['minutes']) }}</span>
                                            @if ($row['idle_minutes'])<div class="small text-body-secondary">Engine on for {{ Track::duration($row['idle_minutes']) }}</div>@endif
                                            @if ($row['no_data'])<div class="small text-body-secondary">Partly no data from the tracker</div>@endif
                                        </td>
                                        <td>{!! $place($row['place']) !!}</td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>

        @if ($track['overspeeds'] !== [])
            <details class="m-fold d-lg-none">
                <summary>Over {{ $t['speed_limit'] }} km/h: {{ count($track['overspeeds']) }} {{ Str::plural('time', count($track['overspeeds'])) }}</summary>
                <div class="m-fold-body">
                    <ul class="list-unstyled mb-0">
                        @foreach ($track['overspeeds'] as $event)
                            <li class="d-flex justify-content-between gap-2 py-1 border-top"><span class="num">{{ $time($event['from']) }} · {!! $place($event['place']) !!}</span><span class="num fw-semibold text-danger-emphasis">{{ $event['speed'] }} km/h</span></li>
                        @endforeach
                    </ul>
                </div>
            </details>
            <x-card :title="'Over '.$t['speed_limit'].' km/h'" flush class="mb-4 d-none d-lg-block">
                <div class="table-responsive">
                    <table class="table mb-0 align-middle">
                        <thead><tr><th scope="col">Time</th><th scope="col" class="text-end">Top speed</th><th scope="col" class="text-end">For about</th><th scope="col">Place</th></tr></thead>
                        <tbody>
                            @foreach ($track['overspeeds'] as $event)
                                <tr>
                                    <td class="num">{{ $time($event['from']) }}</td>
                                    <td class="text-end num fw-semibold text-danger-emphasis">{{ $event['speed'] }} km/h</td>
                                    <td class="text-end num">{{ Track::duration($event['minutes']) }}</td>
                                    <td>{!! $place($event['place']) !!}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-card>
        @endif
    @endif

    <p class="small text-body-secondary">
        MOVO saves one position a minute, so the line joins those points and can cut corners; distance comes from the tracker's own counter.
        Parked {{ Track::duration($t['parked']) }}@if ($t['no_data']) · no data for {{ Track::duration($t['no_data']) }}@endif.
        Times in {{ Track::timezone() }}. Change the over-speed limit on Settings → GPS tracking.
    </p>

    @vite('resources/js/route-map.js')
</x-layouts::app>
