@php
    use App\Domain\Telemetry\Track;
    use App\Support\Money;
    $time = fn ($at) => $at->format('D d M, g:i a');
    $mapLink = fn (?array $p) => $p ? '<a href="'.e(Track::mapUrl($p)).'" target="_blank" rel="noopener">Map</a>' : '';
@endphp

<x-layouts::app title="Plan a trip">
    <x-page-header title="Plan a trip">
        <x-slot:description>Route options from A to B with drive time, tolls, breaks, arrival and fuel, on Google's roads and traffic.</x-slot:description>
    </x-page-header>

    @unless ($enabled)
        <x-card title="Add a Google Maps key" class="mb-4">
            <p>The trip planner uses Google's place search and routes. It needs a key, kept on the server only:</p>
            <ol class="mb-2">
                <li>Create a Google Cloud project with billing.</li>
                <li>Enable <strong>Places API (New)</strong> and <strong>Routes API</strong>.</li>
                <li>Create one API key, restricted to those two APIs (and to the server's IP address in production).</li>
                <li>Put it in the server's <code>.env</code> as <code>GOOGLE_MAPS_KEY=…</code>.</li>
            </ol>
            <p class="small text-body-secondary mb-0">Results are cached by place and departure hour, so normal use stays within Google's free monthly calls. Set a budget alert in Google Cloud.</p>
        </x-card>
    @endunless

    <form method="GET" action="{{ route('plan') }}" class="card mb-4" novalidate>
        <div class="card-body">
            <datalist id="place-options"></datalist>
            <div class="row g-3">
                <div class="col-md-6"><x-input name="from" label="From" :value="$input['from'] ?? ''" list="place-options" autocomplete="off" :data-place-search="route('plan.places')" required /></div>
                <div class="col-md-6"><x-input name="to" label="To" :value="$input['to'] ?? ''" list="place-options" autocomplete="off" :data-place-search="route('plan.places')" required /></div>
                <div class="col-12"><x-input name="stops" label="Places on the way" type="textarea" :value="$input['stops']" :help="'One per line, in order; at most '.\App\Domain\Telemetry\Maps::MAX_STOPS.'.'" /></div>
                <div class="col-md-4"><x-input name="depart" label="Leaving" type="datetime-local" :value="$departure->format('Y-m-d\TH:i')" /></div>
                <div class="col-md-4">
                    <x-input name="vehicle" label="Vehicle" type="select" help="For fuel: its own km per litre and tank size.">
                        <option value="">Any</option>
                        @foreach ($vehicles as $option)<option value="{{ $option->id }}" @selected($vehicle?->id === $option->id)>{{ $option->displayRegistration() }}</option>@endforeach
                    </x-input>
                </div>
                <div class="col-md-4 d-flex align-items-start pt-md-4"><x-button type="submit" icon="route" class="mt-md-2" :disabled="! $enabled">Plan route</x-button></div>
            </div>
        </div>
    </form>

    @if ($error)<div class="alert alert-danger" role="alert">{{ $error }}</div>@endif

    @if ($chosen)
        @if (count($routes) > 1)
            <x-card title="Route options" flush class="mb-4">
                <div class="table-responsive">
                    <table class="table mb-0 align-middle">
                        <thead><tr><th scope="col">Via</th><th scope="col" class="text-end">Km</th><th scope="col" class="text-end">Drive time</th><th scope="col" class="text-end">Tolls</th><th scope="col"></th></tr></thead>
                        <tbody>
                            @foreach ($routes as $i => $r)
                                <tr @if ($i === $chosenIndex) class="table-active" @endif>
                                    <td>{{ $r['summary'] ?: 'Route '.($i + 1) }}</td>
                                    <td class="text-end num">{{ number_format($r['km'], 1) }}</td>
                                    <td class="text-end num">{{ Track::duration($r['minutes']) }}</td>
                                    <td class="text-end num">{{ $r['toll_minor'] === null ? '—' : Money::format($r['toll_minor']) }}</td>
                                    <td class="text-end">
                                        @if ($i === $chosenIndex)<span class="small text-body-secondary">Shown</span>
                                        @else<a href="{{ route('plan', [...request()->query(), 'route' => $i]) }}">Show</a>@endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-card>
        @endif

        <div class="row g-3 mb-4">
            <div class="col-6 col-lg-3"><x-stat label="Distance" :value="$chosen['km']" :display="number_format($chosen['km'], 1).' km'" icon="route" /></div>
            <div class="col-6 col-lg-3"><x-stat label="Drive time" :value="$chosen['minutes']" :display="Track::duration($chosen['minutes'])" icon="navigation" /></div>
            <div class="col-6 col-lg-3"><x-stat label="Arrives about" :value="$plan['arrival']->getTimestamp()" :display="$plan['arrival']->format('D g:i a')" icon="flag" /></div>
            <div class="col-6 col-lg-3"><x-stat label="Fuel (estimate)" :value="$plan['fuel']['litres']" :display="$plan['fuel']['litres'].' L'.($plan['fuel']['cost_minor'] ? ' · '.Money::format($plan['fuel']['cost_minor']) : '')" icon="fuel" /></div>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-lg-7">
                <x-card flush>
                    <div data-route-map="{{ json_encode(['points' => $chosen['points'], 'labels' => ['start' => 'From: '.$input['from'], 'end' => 'To: '.$input['to']],
                        'stops' => array_map(fn ($s) => ['lat' => $s['point']['lat'], 'lng' => $s['point']['lng'], 'label' => ($s['kind'] === 'halt' ? 'Night halt' : 'Break').' about '.$s['at']->format('g:i a')], array_filter($plan['stops'], fn ($s) => $s['point']))]) }}"
                        style="height: 420px" class="rounded" role="region" aria-label="Map of the route, with the suggested breaks. The same plan is listed beside it."></div>
                </x-card>
            </div>
            <div class="col-lg-5">
                <x-card title="The trip">
                    <ol class="list-unstyled mb-0 d-grid gap-2">
                        <li><span class="fw-medium">{{ $time($departure) }}</span> · leave {{ $input['from'] }}</li>
                        @foreach ($stopList as $place)<li class="small text-body-secondary">via {{ $place }}</li>@endforeach
                        @foreach ($plan['stops'] as $s)
                            <li>
                                <span class="fw-medium">{{ $time($s['at']) }}</span> ·
                                @if ($s['kind'] === 'halt')
                                    <x-status tone="warning" icon="moon">Night halt</x-status> after {{ Track::duration($s['drive']) }} of driving ({{ config('gps.plan.halt_hours') }} h rest)
                                    @php
                                        $halt = $s['point'] ? $partners->filter(fn ($p) => $p->group() === 'stay')->whereNotNull('latitude')
                                            ->filter(fn ($p) => \App\Domain\Telemetry\Places::metres($p->latitude, $p->longitude, $s['point']['lat'], $s['point']['lng']) < 25000) : collect();
                                    @endphp
                                    @if ($halt->isNotEmpty())<div class="small">Our stays near the halt: {{ $halt->pluck('name')->implode(', ') }}</div>@endif
                                @else
                                    {{ \App\Domain\Telemetry\Analytics::BREAK_MINUTES }}-minute break after {{ Track::duration($s['drive']) }} of driving
                                @endif
                                {!! $mapLink($s['point']) !!}
                            </li>
                        @endforeach
                        <li><span class="fw-medium">{{ $time($plan['arrival']) }}</span> · arrive {{ $input['to'] }}</li>
                    </ol>
                    <hr>
                    <p class="mb-1">Fuel: about {{ $plan['fuel']['litres'] }} L at {{ $plan['fuel']['kmpl'] }} km a litre
                        <span class="small text-body-secondary">({{ $plan['fuel']['measured'] ? 'this vehicle\'s own figure' : 'a default: pick a vehicle with full-tank fills for its own' }})</span>.</p>
                    @foreach ($plan['fuel_stops'] as $f)<p class="mb-1"><x-icon name="fuel" /> Fill up by about {{ number_format($f['km']) }} km {!! $mapLink($f['point']) !!}</p>@endforeach
                    @if ($chosen['toll_minor'] !== null)<p class="mb-1">Tolls: about {{ Money::format($chosen['toll_minor']) }}.</p>@endif
                    @if ($past)<p class="mb-1">Your past trips on this journey took about {{ Track::duration($past) }}.</p>@endif
                    <p class="small text-body-secondary mb-0">Times are estimates from Google's traffic for the departure time, with breaks every {{ Track::duration(\App\Domain\Telemetry\Insights::LONG_STRETCH_MINUTES) }} of driving.</p>
                    @can('bookings.manage')
                        <div class="mt-3">
                            <x-button icon="plus" :href="route('bookings.create', ['pickup' => $input['from'], 'drop' => $input['to'], 'itinerary' => $input['stops'], 'plan_km' => (int) round($chosen['km'])])">Create booking from this plan</x-button>
                        </div>
                    @endcan
                </x-card>
            </div>
        </div>
        @include('partners._near', ['partners' => $partners, 'title' => 'Our hotels and restaurants on the way',
            'empty' => 'None of our hotels or restaurants is within '.\App\Domain\Parties\Partners::NEAR_KM.' km of this road.', 'addPlace' => $input['to'] ?? null])
        @vite('resources/js/route-map.js')
    @elseif ($enabled)
        @vite('resources/js/route-map.js')
    @endif
</x-layouts::app>
