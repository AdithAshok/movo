@php
    use App\Domain\Telemetry\Track;
    use App\Support\Money;
    $today = app(App\Domain\Tenancy\CurrentOrganization::class)->today()->toDateString();
    $days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
@endphp

<x-layouts::app title="GPS analytics">
    <x-page-header title="GPS analytics">
        <x-slot:description>Where a vehicle goes, when it drives, how much it is used, idling, fuel and driving, from its GPS positions, fuel entries and duties.</x-slot:description>
    </x-page-header>

    <x-session-status class="mb-3" />
    <x-error-summary class="mb-3" />

    @if (! $vehicle)
        <x-card><x-empty-state title="No vehicle has a GPS tracker yet" icon="satellite">Connect one on Settings → GPS tracking.</x-empty-state></x-card>
    @else
        @php
            $t = $a['totals'];
            $maxVisits = max([1, ...array_column($a['places']['top'], 'visits')]);
            $maxCell = max([1, ...array_column($a['density'], 'count')]);
            $placeLabel = fn ($p) => ($p['place']->name ?? 'Unnamed place').' · '.$p['visits'].' '.Str::plural('visit', $p['visits']).' · '.Track::duration($p['minutes']);
            $grid = $a['patterns']['grid'];
            $maxGrid = max([1, ...array_map('max', $grid)]);
        @endphp

        <form method="GET" action="{{ route('gps.analytics') }}" class="d-flex flex-wrap align-items-end gap-2 mb-3">
            <div>
                <x-input name="vehicle" label="Vehicle" type="select">
                    @foreach ($vehicles as $option)<option value="{{ $option->id }}" @selected($option->id === $vehicle->id)>{{ $option->displayRegistration() }}</option>@endforeach
                </x-input>
            </div>
            <div><x-input name="from" label="From" type="date" :value="$from->toDateString()" :max="$today" /></div>
            <div><x-input name="to" label="To" type="date" :value="$to->toDateString()" :max="$today" /></div>
            <div class="mb-3"><x-button type="submit" variant="secondary">Show</x-button></div>
        </form>
        @if ($clamped)<div class="alert alert-info" role="status">Analytics covers at most {{ \App\Domain\Telemetry\Http\GpsHistoryController::MAX_DAYS }} days: showing from {{ $from->format('d M Y') }}.</div>@endif

        <div class="row g-3 mb-4">
            <div class="col-6 col-md-4 col-xl-2"><x-stat label="Km driven" :value="$t['km']" :display="number_format($t['km'], 1)" icon="route" /></div>
            <div class="col-6 col-md-4 col-xl-2"><x-stat label="Days used" :value="$a['use']['used']" :display="$a['use']['used'].' of '.$a['use']['days']" icon="calendar-check" /></div>
            <div class="col-6 col-md-4 col-xl-2"><x-stat label="Driving per day used" :value="$a['use']['driving_per_day']" :display="Track::duration($a['use']['driving_per_day'])" icon="navigation" /></div>
            <div class="col-6 col-md-4 col-xl-2"><x-stat label="Km with no duty" :value="$t['km_no_duty']" :display="number_format($t['km_no_duty'], 1)" tone="warning" icon="circle-pause" /></div>
            <div class="col-6 col-md-4 col-xl-2"><x-stat label="Idling cost (estimate)" :value="$a['idling']['cost_minor'] ?? 0" :display="$a['idling']['cost_minor'] === null ? '—' : Money::format($a['idling']['cost_minor'])" tone="warning" icon="timer" /></div>
            <div class="col-6 col-md-4 col-xl-2"><x-stat label="Usual km per litre" :value="$a['fuel']['median_kmpl'] ?? 0" :display="$a['fuel']['median_kmpl'] ?? '—'" icon="fuel" /></div>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-xl-6">
                <x-card title="Places it stops at" flush>
                    @if ($a['places']['top'] === [])
                        <p class="p-3 mb-0 text-body-secondary">No stops of {{ \App\Domain\Telemetry\Analytics::PLACE_STOP_MINUTES }} minutes or more in this period.</p>
                    @else
                        <div data-route-map="{{ json_encode(['circles' => array_map(fn ($p) => ['lat' => $p['lat'], 'lng' => $p['lng'], 'radius' => 120 + 480 * $p['visits'] / $maxVisits, 'label' => $placeLabel($p)], $a['places']['top'])]) }}"
                            style="height: 320px" role="region" aria-label="Map of the places in the table below, circles sized by visits."></div>
                        @if ($base = $a['places']['base'])
                            <form method="POST" action="{{ route('places.store') }}" class="d-flex flex-wrap align-items-center gap-2 p-3 border-bottom">
                                @csrf
                                <input type="hidden" name="latitude" value="{{ $base['lat'] }}"><input type="hidden" name="longitude" value="{{ $base['lng'] }}"><input type="hidden" name="is_base" value="1">
                                <span class="small">Parked here most nights ({{ $base['nights'] }}): is it where the vehicle is kept?</span>
                                <input type="text" name="name" value="{{ $base['place']->name ?? 'Base' }}" class="form-control form-control-sm" style="max-width: 12rem" aria-label="Name for the base" required>
                                <x-button type="submit" size="sm" variant="secondary" icon="house">Mark as base</x-button>
                            </form>
                        @endif
                        <div class="table-responsive">
                            <table class="table mb-0 align-middle">
                                <thead><tr><th scope="col">Place</th><th scope="col" class="text-end">Visits</th><th scope="col" class="text-end">Time there</th><th scope="col">Last</th></tr></thead>
                                <tbody>
                                    @foreach ($a['places']['top'] as $i => $p)
                                        <tr>
                                            <td>
                                                @if ($p['place'])
                                                    <span class="fw-medium">{{ $p['place']->name }}</span>@if ($p['place']->is_base) <x-status icon="house">Base</x-status>@endif
                                                @else
                                                    <form method="POST" action="{{ route('places.store') }}" class="d-flex gap-1">
                                                        @csrf
                                                        <input type="hidden" name="latitude" value="{{ $p['lat'] }}"><input type="hidden" name="longitude" value="{{ $p['lng'] }}">
                                                        <input type="text" name="name" class="form-control form-control-sm" placeholder="Name this place" aria-label="Name for place {{ $i + 1 }}" required maxlength="100">
                                                        <x-button type="submit" size="sm" variant="ghost" icon="check" aria-label="Save name" />
                                                    </form>
                                                @endif
                                                <a href="{{ Track::mapUrl($p) }}" target="_blank" rel="noopener" class="small">Map</a>
                                            </td>
                                            <td class="text-end num">{{ $p['visits'] }}</td>
                                            <td class="text-end num">{{ Track::duration($p['minutes']) }}</td>
                                            <td class="num text-nowrap">{{ $p['last']->format('d M, g:i a') }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </x-card>
            </div>
            <div class="col-xl-6">
                <x-card title="Where it drives most" flush>
                    @if ($a['density'] === [])
                        <p class="p-3 mb-0 text-body-secondary">No positions saved in this period.</p>
                    @else
                        <div data-route-map="{{ json_encode(['circles' => array_map(fn ($c) => ['lat' => $c['lat'], 'lng' => $c['lng'], 'radius' => 80 + 170 * sqrt($c['count'] / $maxCell), 'label' => $c['count'].' positions'], $a['density'])]) }}"
                            style="height: 320px" role="region" aria-label="Map of where positions were saved: bigger circles where the vehicle spends more time."></div>
                        <p class="small text-body-secondary p-3 mb-0">Each circle is a square of about 500 m; bigger means more positions saved there (one a minute while the tracker is on).</p>
                    @endif
                </x-card>
            </div>
        </div>

        <x-card title="When it drives" class="mb-4">
            <div class="row g-3 mb-3">
                <div class="col-6 col-lg-3"><div class="small text-body-secondary">Trips</div><div class="h4 num mb-0">{{ $t['trips'] }}</div></div>
                <div class="col-6 col-lg-3"><div class="small text-body-secondary">Average trip</div><div class="h4 num mb-0">{{ number_format($a['patterns']['average_km'], 1) }} km · {{ Track::duration($a['patterns']['average_minutes']) }}</div></div>
                <div class="col-6 col-lg-3"><div class="small text-body-secondary">Longest trip</div>
                    <div class="h4 num mb-0">@if ($long = $a['patterns']['longest']){{ number_format($long['km'], 1) }} km <span class="small fw-normal">{{ $long['from']->format('d M') }}</span>@else — @endif</div></div>
                <div class="col-6 col-lg-3"><div class="small text-body-secondary">Busiest day</div>
                    <div class="h4 num mb-0">@if ($busy = $a['patterns']['busiest_day']){{ number_format($busy['km'], 1) }} km <span class="small fw-normal">{{ \Carbon\CarbonImmutable::parse($busy['date'])->format('D d M') }}</span>@else — @endif</div></div>
            </div>
            <div class="table-responsive">
                <table class="table table-sm mb-0 text-center small" aria-describedby="grid-help">
                    <caption id="grid-help" class="caption-top">Trips started, by day of the week and hour</caption>
                    <thead><tr><th scope="col"></th>@for ($h = 0; $h < 24; $h++)<th scope="col" class="fw-normal num">{{ $h }}</th>@endfor</tr></thead>
                    <tbody>
                        @foreach ($grid as $dow => $hours)
                            <tr>
                                <th scope="row" class="fw-normal text-start">{{ $days[$dow - 1] }}</th>
                                @foreach ($hours as $count)
                                    <td class="num" @if ($count) style="background: rgba(var(--bs-primary-rgb), {{ round(0.15 + 0.6 * $count / $maxGrid, 2) }})" @endif>{{ $count ?: '' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>

        <div class="row g-4 mb-4">
            <div class="col-lg-6">
                <x-card title="Trips by week" flush>
                    @if ($a['patterns']['weeks'] === [])
                        <p class="p-3 mb-0 text-body-secondary">No trips in this period.</p>
                    @else
                        <table class="table mb-0">
                            <thead><tr><th scope="col">Week from</th><th scope="col" class="text-end">Trips</th><th scope="col" class="text-end">Km</th></tr></thead>
                            <tbody>
                                @foreach ($a['patterns']['weeks'] as $week => $w)
                                    <tr><td>{{ \Carbon\CarbonImmutable::parse($week)->format('d M') }}</td><td class="text-end num">{{ $w['trips'] }}</td><td class="text-end num">{{ number_format($w['km'], 1) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </x-card>
            </div>
            <div class="col-lg-6">
                <x-card title="Regular journeys" flush>
                    @if ($a['patterns']['journeys'] === [])
                        <p class="p-3 mb-0 text-body-secondary">Name the places it stops at: journeys between named places show here with their usual time.</p>
                    @else
                        <table class="table mb-0">
                            <thead><tr><th scope="col">Journey</th><th scope="col" class="text-end">Times</th><th scope="col" class="text-end">Usually takes</th></tr></thead>
                            <tbody>
                                @foreach ($a['patterns']['journeys'] as $j)
                                    <tr><td>{{ $j['name'] }}</td><td class="text-end num">{{ $j['count'] }}</td><td class="text-end num">{{ Track::duration($j['usual_minutes']) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </x-card>
            </div>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-lg-5">
                <x-card title="Use and idling">
                    <dl class="row mb-0">
                        <dt class="col-7 fw-normal">Days used / not used</dt><dd class="col-5 text-end num">{{ $a['use']['used'] }} / {{ $a['use']['idle_days'] }}</dd>
                        <dt class="col-7 fw-normal">Km on duty</dt><dd class="col-5 text-end num">{{ number_format($t['km'] - $t['km_no_duty'], 1) }}</dd>
                        <dt class="col-7 fw-normal">Km with no duty</dt><dd class="col-5 text-end num">{{ number_format($t['km_no_duty'], 1) }}</dd>
                        <dt class="col-7 fw-normal">Engine on, standing</dt><dd class="col-5 text-end num">{{ Track::duration($a['idling']['minutes']) }}</dd>
                        <dt class="col-7 fw-normal">Fuel burnt idling (estimate)</dt><dd class="col-5 text-end num">{{ $a['idling']['litres'] }} L</dd>
                        <dt class="col-7 fw-normal">Its cost</dt><dd class="col-5 text-end num mb-0">{{ $a['idling']['cost_minor'] === null ? 'Needs a fuel entry with litres' : Money::format($a['idling']['cost_minor']) }}</dd>
                    </dl>
                    <p class="small text-body-secondary mt-2 mb-0">Estimate: {{ config('gps.idle_litres_per_hour') }} L an hour with the engine on, at the latest fuel price{{ $a['idling']['price_minor'] ? ' ('.Money::format($a['idling']['price_minor']).' a litre)' : '' }}.</p>
                </x-card>
            </div>
            <div class="col-lg-7">
                <x-card title="Fuel" flush>
                    <div class="d-flex flex-wrap gap-4 p-3 border-bottom">
                        <div><div class="small text-body-secondary">Bought</div><div class="num fw-semibold">{{ $a['fuel']['litres'] }} L · {{ Money::format($a['fuel']['amount_minor']) }}</div></div>
                        <div><div class="small text-body-secondary">Fuel per km</div><div class="num fw-semibold">{{ $a['fuel']['per_km_minor'] === null ? '—' : Money::format($a['fuel']['per_km_minor']) }}</div></div>
                        <div><div class="small text-body-secondary">Fills that look wrong</div><div @class(['num fw-semibold', 'text-danger-emphasis' => $a['fuel']['flagged']])>{{ $a['fuel']['flagged'] }}</div></div>
                    </div>
                    @if ($a['fuel']['fills'] === [])
                        <p class="p-3 mb-0 text-body-secondary">No fuel entries with litres in this period.</p>
                    @else
                        <div class="table-responsive">
                            <table class="table mb-0 align-middle">
                                <thead><tr><th scope="col">Date</th><th scope="col" class="text-end">Litres</th><th scope="col" class="text-end">Amount</th><th scope="col" class="text-end">Km per litre</th><th scope="col" class="text-end">Fuel a km</th><th scope="col">Check</th></tr></thead>
                                <tbody>
                                    @foreach ($a['fuel']['fills'] as $fill)
                                        <tr>
                                            <td class="text-nowrap"><a href="{{ route('expenses.show', $fill['expense']) }}">{{ $fill['expense']->spent_on->format('d M') }}</a>@if ($fill['expense']->full_tank) <span class="small text-body-secondary">full</span>@endif</td>
                                            <td class="text-end num">{{ $fill['litres'] }}</td>
                                            <td class="text-end num">{{ Money::format($fill['expense']->amount_minor) }}</td>
                                            <td class="text-end num">@if ($fill['kmpl']){{ $fill['kmpl'] }} <span class="small text-body-secondary">({{ round($fill['km']) }} km)</span>@else — @endif</td>
                                            <td class="text-end num">{{ $fill['per_km_minor'] === null ? '—' : Money::format($fill['per_km_minor']) }}</td>
                                            <td>@forelse ($fill['flags'] as $flag)<x-status tone="danger" icon="triangle-alert">{{ $flag }}</x-status>@empty<span class="text-body-secondary small">OK</span>@endforelse</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                    <p class="small text-body-secondary p-3 mb-0 border-top">Km per litre is measured between two full-tank fills, by the GPS km, and so is fuel a km (what was bought since the last full tank, over the km since). Read down the list for the trend. Tick “Filled the tank to full” on fuel entries to get it.</p>
                </x-card>
            </div>
        </div>

        <x-card title="Driving, by driver" flush class="mb-4">
            @if ($a['drivers'] === [])
                <p class="p-3 mb-0 text-body-secondary">No duties started in this period.</p>
            @else
                <div class="table-responsive">
                    <table class="table mb-0 align-middle">
                        <thead><tr><th scope="col">Driver</th><th scope="col" class="text-end">Duties</th><th scope="col" class="text-end">Km</th><th scope="col" class="text-end">Driving</th>
                            <th scope="col" class="text-end">Over {{ Track::speedLimit() }} km/h</th><th scope="col" class="text-end">Night</th><th scope="col" class="text-end">Longest without a break</th><th scope="col" class="text-end">Score</th></tr></thead>
                        <tbody>
                            @foreach ($a['drivers'] as $d)
                                <tr>
                                    <td>{{ $d['driver']->name }}</td>
                                    <td class="text-end num">{{ $d['duties'] }}</td>
                                    <td class="text-end num">{{ number_format($d['km'], 1) }}</td>
                                    <td class="text-end num">{{ Track::duration($d['driving']) }}</td>
                                    <td class="text-end num">{{ Track::duration($d['overspeed']) }}</td>
                                    <td class="text-end num">{{ Track::duration($d['night']) }}</td>
                                    <td class="text-end num">{{ Track::duration($d['longest']) }}</td>
                                    <td class="text-end">
                                        <span @class(['num fw-semibold', 'text-danger-emphasis' => $d['score'] < 60, 'text-warning-emphasis' => $d['score'] >= 60 && $d['score'] < 80])>{{ $d['score'] }}</span>
                                        <div class="small text-body-secondary">@foreach (array_filter($d['factors']) as $factor => $points){{ $factor }} −{{ $points }}@if (! $loop->last) · @endif @endforeach</div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            <p class="small text-body-secondary p-3 mb-0 border-top">Score out of 100, from the duties' GPS: points come off for time over the speed limit, engine on while standing, night driving (22:00–05:00) and driving more than 2½ hours without a {{ \App\Domain\Telemetry\Analytics::BREAK_MINUTES }}-minute break.</p>
        </x-card>

        @if ($places->isNotEmpty())
            <x-card title="Named places" flush class="mb-4">
                <ul class="list-group list-group-flush">
                    @foreach ($places as $place)
                        <li class="list-group-item d-flex justify-content-between align-items-center gap-2">
                            <span>{{ $place->name }}@if ($place->is_base) <x-status icon="house">Base</x-status>@endif <span class="small text-body-secondary">· within {{ $place->radius_m }} m</span></span>
                            <div class="d-flex align-items-center gap-1">
                                <form method="POST" action="{{ route('places.alerts', $place) }}">
                                    @csrf
                                    <x-button type="submit" size="sm" :variant="$place->alert_on_visit ? 'primary' : 'secondary'" :icon="$place->alert_on_visit ? 'bell-ring' : 'bell-off'"
                                        aria-pressed="{{ $place->alert_on_visit ? 'true' : 'false' }}" :title="'Alert when a vehicle arrives at or leaves '.$place->name">{{ $place->alert_on_visit ? 'Alerts on' : 'Alerts off' }}</x-button>
                                </form>
                                <form method="POST" action="{{ route('places.destroy', $place) }}">
                                    @csrf @method('DELETE')
                                    <x-button type="submit" size="sm" variant="ghost" icon="trash-2" :aria-label="'Remove '.$place->name" />
                                </form>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </x-card>
        @endif

        <p class="small text-body-secondary">Worked out from one GPS position a minute; refreshed every 10 minutes. Times in {{ Track::timezone() }}.</p>
        @vite('resources/js/route-map.js')
    @endif
</x-layouts::app>
