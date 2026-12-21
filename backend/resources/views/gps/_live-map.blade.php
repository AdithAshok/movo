@php
    use App\Domain\Telemetry\Gps;
    $timezone = app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone;
    $when = fn ($position) => $position->fixed_at->copy()->timezone($timezone)->format('d M, g:i a').' ('.$position->fixed_at->diffForHumans().')';
@endphp
{{-- Not .visible: on phones every part of the map is fixed to the screen, so this box is 0 px tall and never counts as seen. --}}
<div wire:poll.15s>
    @if ($vehicles->isEmpty())
        <x-card>
            <x-empty-state title="No GPS trackers yet" icon="map-pin">
                Connect a vehicle's tracker on Settings → GPS tracking to see it here.
                @can('settings.manage')<div class="mt-3"><x-button :href="route('gps.settings')" icon="settings">GPS tracking settings</x-button></div>@endcan
            </x-empty-state>
        </x-card>
    @else
        @php
            $position = $current ? $positions->get($current->id) : null;
            [$label, $tone, $icon] = Gps::STATES[Gps::state($position)];
            $chips = ['all' => ['All', $vehicles->count()], 'moving' => ['Moving', $counts['moving']], 'parked' => ['Parked', $counts['parked']], 'no-signal' => ['No signal', $counts['no-signal']]];
            $bg = ['success' => 'success', 'warning' => 'warning', 'danger' => 'danger'][$tone] ?? 'secondary';
        @endphp
        <div class="row g-4">
            <div class="col-lg-8 order-lg-2 live-map-canvas">
                {{-- Leaflet keeps its own DOM (wire:ignore); each refresh only changes data-fleet, which the map script watches. --}}
                <div id="fleet-map-data" data-fleet="{{ json_encode($fleet) }}" hidden></div>
                <x-card flush class="mb-3">
                    <div wire:ignore data-fleet-map="#fleet-map-data" class="fleet-map rounded"
                        role="region" aria-label="Map of the vehicles, coloured by state, with their last two hours. The same vehicles are listed with it."></div>
                </x-card>
                <p class="small text-body-secondary mb-0 d-none d-lg-block">A tracker sleeps while the ignition is off, so a parked vehicle shows its last position. Lines are the last two hours; shaded circles are named places.</p>
            </div>

            {{-- Phones: search and filters float over the map. --}}
            <div class="map-float d-lg-none">
                <label class="map-search">
                    <x-icon name="search" size="18" />
                    <span class="visually-hidden">Find vehicle or driver</span>
                    <input type="search" wire:model.live.debounce.300ms="search" placeholder="Find vehicle or driver" autocomplete="off">
                </label>
                <div class="map-chips" role="group" aria-label="Show vehicles">
                    @foreach ($chips as $key => [$chipLabel, $count])
                        <button type="button" wire:click="$set('show', '{{ $key }}')" @class(['map-chip', 'active' => $show === $key]) aria-pressed="{{ $show === $key ? 'true' : 'false' }}">{{ $chipLabel }} {{ $count }}</button>
                    @endforeach
                    @if (config('services.google_maps.browser_key'))
                        {{-- Map layers: kept by the map script, so Livewire leaves them alone. --}}
                        <span wire:ignore class="d-contents">
                            <button type="button" class="map-chip" data-map-layer="traffic" aria-pressed="false"><x-icon name="traffic-cone" size="16" /> Traffic</button>
                            <button type="button" class="map-chip" data-map-layer="satellite" aria-pressed="false"><x-icon name="satellite" size="16" /> Satellite</button>
                        </span>
                    @endif
                </div>
            </div>

            {{-- Phones: the chosen vehicle in a panel at the bottom; swipe up (or tap the handle) for the whole list. --}}
            <section class="map-sheet d-lg-none" aria-labelledby="map-sheet-title"
                x-data="{ open: false, y: 0, end(e) { const d = e.changedTouches[0].clientY - this.y; if (d < -30) this.open = true; else if (d > 30 && this.$el.scrollTop === 0) this.open = false; } }"
                :class="{ 'is-open': open }" @touchstart.passive="y = $event.touches[0].clientY" @touchend="end($event)">
                <button type="button" class="map-sheet-handle" @click="open = ! open" :aria-expanded="open" aria-controls="map-sheet-list" aria-label="Show all vehicles"></button>
                <div class="d-flex justify-content-between align-items-baseline gap-2">
                    <h1 id="map-sheet-title" class="h5 fw-bold mb-0">{{ $shown->count() }} {{ Str::plural('vehicle', $shown->count()) }}</h1>
                    <span class="small text-body-secondary" x-text="open ? 'Swipe down to close' : 'Swipe up for the list'">Swipe up for the list</span>
                </div>

                @if ($current)
                    <div class="d-flex gap-3 align-items-start">
                        <span class="map-sheet-icon bg-{{ $bg }}-subtle text-{{ $bg }}-emphasis"><x-icon name="bus" size="22" /></span>
                        <div class="flex-grow-1" style="min-width: 0">
                            <p class="fw-bold mb-0">{{ $current->displayRegistration() }}@if ($current->model) · {{ $current->model }}@endif</p>
                            <p class="small text-body-secondary mb-0">{{ $label }}@if ($position && $label === 'Moving') {{ $position->speed_kmh }} km/h @endif @if ($position)· <span data-ago="{{ $position->fixed_at->timestamp }}">{{ $position->fixed_at->diffForHumans(short: true) }}</span>@endif</p>
                            @if ($where)<p class="small mb-0 text-truncate"><x-icon name="map-pin" size="14" /> {{ $where }}</p>@endif
                            @if ($duty)<p class="small text-body-secondary mb-0 text-truncate">{{ $duty->driver->name }} · {{ $duty->booking ? Str::afterLast($duty->booking->number, '/').' '.$duty->booking->route() : $duty->number }}</p>@endif
                        </div>
                    </div>
                    @php
                        $phone = $phones->get($current->id);
                        $tracker = $trackers->get($current->id);
                    @endphp
                    @if ($phone || $tracker || $current->gpsTracker?->last_error || $duty)
                        <div class="d-flex flex-wrap gap-2">
                            @if ($phone)<span class="map-tag bg-primary-subtle text-primary-emphasis">Phone ±{{ $phone->accuracy_m }} m · <span data-ago="{{ $phone->fixed_at->timestamp }}">{{ $phone->fixed_at->diffForHumans(short: true) }}</span></span>
                            @elseif ($duty)<span class="map-tag">Phone sharing off</span>@endif
                            @if ($tracker)<span class="map-tag">Tracker · <span data-ago="{{ $tracker->fixed_at->timestamp }}">{{ $tracker->fixed_at->diffForHumans(short: true) }}</span></span>@endif
                            @if (\App\Domain\Telemetry\PhoneTracking::apart($phone, $tracker))<span class="map-tag bg-warning-subtle text-warning-emphasis">Phone not in the vehicle?</span>
                            @elseif ($phone && $tracker && $tracker->fixed_at->gt(now()->subMinutes(5)))<span class="map-tag bg-success-subtle text-success-emphasis">Phone in the vehicle</span>@endif
                            @if ($current->gpsTracker?->last_error)<span class="map-tag text-danger-emphasis">Last check failed</span>@endif
                        </div>
                    @endif
                    <div class="map-actions">
                        @if ($duty?->driver->phone)<a href="tel:{{ $duty->driver->phone }}" class="btn btn-primary" aria-label="Call the driver"><x-icon name="phone" /> Call</a>@endif
                        <a href="{{ route('gps.history', $current) }}" class="btn btn-secondary"><x-icon name="history" /> History</a>
                        @if ($duty)<a href="{{ route('duties.show', $duty) }}#share" class="btn btn-secondary"><x-icon name="share-2" /> Share</a>@endif
                    </div>
                @else
                    <p class="text-body-secondary mb-0">No vehicle matches. <button type="button" class="btn btn-link p-0 align-baseline" wire:click="$set('search', ''); $set('show', 'all')">Show all</button></p>
                @endif

                <div id="map-sheet-list" x-show="open" x-cloak>
                    <ul class="list-group list-group-flush border-top">
                        @foreach ($shown as $vehicle)
                            @php [$rowLabel, $rowTone, $rowIcon] = Gps::STATES[Gps::state($positions->get($vehicle->id))]; @endphp
                            <li class="list-group-item px-0">
                                <button type="button" class="btn btn-ghost w-100 text-start d-flex justify-content-between align-items-center gap-2 px-0"
                                    wire:click="$set('selected', {{ $vehicle->id }})" @click="open = false" @if ($current?->id === $vehicle->id) aria-current="true" @endif>
                                    <span><span class="fw-medium">{{ $vehicle->displayRegistration() }}</span><span class="d-block small text-body-secondary">{{ $duties->get($vehicle->id)?->driver->name ?? 'No duty running' }}</span></span>
                                    <x-status :tone="$rowTone" :icon="$rowIcon">{{ $rowLabel }}</x-status>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                    @if ($position)
                        <p class="small text-body-secondary mb-0">{{ $when($position) }} · <a href="{{ Gps::mapUrl($position) }}" target="_blank" rel="noopener">Open in Google Maps</a></p>
                    @endif
                </div>
            </section>

            {{-- Wider screens: the list and the chosen vehicle beside the map. --}}
            <div class="col-lg-4 order-lg-1 d-none d-lg-block">
                <x-card flush class="mb-3">
                    <ul class="list-group list-group-flush">
                        @foreach ($shown as $vehicle)
                            @php
                                $vehiclePosition = $positions->get($vehicle->id);
                                [$rowLabel, $rowTone, $rowIcon] = Gps::STATES[Gps::state($vehiclePosition)];
                            @endphp
                            <li class="list-group-item p-0">
                                <button type="button" wire:click="$set('selected', {{ $vehicle->id }})" @class(['btn btn-ghost w-100 text-start rounded-0 px-3 py-2', 'active' => $current?->id === $vehicle->id])
                                    @if ($current?->id === $vehicle->id) aria-current="true" @endif>
                                    <span class="d-flex justify-content-between align-items-center gap-2">
                                        <span class="fw-medium">{{ $vehicle->displayRegistration() }}</span>
                                        <x-status :tone="$rowTone" :icon="$rowIcon">{{ $rowLabel }}</x-status>
                                    </span>
                                    <span class="d-block small text-body-secondary">{{ $vehiclePosition ? $vehiclePosition->speed_kmh.' km/h · '.$vehiclePosition->fixed_at->diffForHumans() : 'Waiting for the first position' }}</span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </x-card>

                @if ($current)
                    <x-card :title="$current->displayRegistration()">
                        @if ($duty)
                            <p class="mb-2">
                                <a href="{{ route('duties.show', $duty) }}" class="fw-medium">{{ $duty->driver->name }}</a>
                                <span class="small text-body-secondary">· {{ $duty->booking?->route() ?? $duty->number }}</span>
                            </p>
                        @endif
                        <div class="d-flex flex-wrap gap-2 mb-3">
                            @if ($duty?->driver->phone)<x-contact-buttons :phone="$duty->driver->phone" who="driver" />@endif
                            <x-button size="sm" variant="secondary" icon="history" :href="route('gps.history', $current)">History</x-button>
                            @if ($duty)<x-button size="sm" variant="secondary" icon="share-2" :href="route('duties.show', $duty).'#share'">Share trip</x-button>@endif
                        </div>
                        @if ($position)
                            <dl class="row mb-0">
                                <dt class="col-sm-4 fw-medium text-body-secondary">Last position</dt><dd class="col-sm-8">{{ $when($position) }}</dd>
                                <dt class="col-sm-4 fw-medium text-body-secondary">Speed</dt><dd class="col-sm-8 num">{{ $position->speed_kmh }} km/h</dd>
                                @if ($duty)
                                    @php $phone = $phones->get($current->id); @endphp
                                    <dt class="col-sm-4 fw-medium text-body-secondary">Driver's phone</dt>
                                    <dd class="col-sm-8">{{ $phone ? 'Sharing · ±'.$phone->accuracy_m.' m · '.$phone->fixed_at->diffForHumans() : 'Sharing off' }}
                                        @if (\App\Domain\Telemetry\PhoneTracking::apart($phone, $trackers->get($current->id)))<x-status tone="warning" icon="triangle-alert">More than {{ \App\Domain\Telemetry\PhoneTracking::APART_METRES }} m from the tracker: phone not in the vehicle?</x-status>@endif
                                    </dd>
                                @endif
                                <dt class="col-sm-4 fw-medium text-body-secondary">Ignition</dt><dd class="col-sm-8">{{ $position->ignition === null ? 'Not reported' : ($position->ignition ? 'On' : 'Off') }}</dd>
                                <dt class="col-sm-4 fw-medium text-body-secondary">Place</dt>
                                <dd class="col-sm-8">@if ($where){{ $where }} · @endif<span class="num">{{ $position->latitude }}, {{ $position->longitude }}</span> · <a href="{{ Gps::mapUrl($position) }}" target="_blank" rel="noopener">Open in Google Maps</a></dd>
                                @foreach ($position->extra ?? [] as $key => $reading)
                                    <dt class="col-sm-4 fw-medium text-body-secondary">{{ Str::headline($key) }}</dt><dd class="col-sm-8 num">{{ is_bool($reading) ? ($reading ? 'Yes' : 'No') : $reading }}</dd>
                                @endforeach
                                <dt class="col-sm-4 fw-medium text-body-secondary">Tracker</dt><dd class="col-sm-8 mb-0">{{ $current->gpsTracker?->providerLabel() ?? 'None: the driver\'s phone' }}@if ($current->gpsTracker?->last_error)<div class="small text-danger-emphasis">Last check failed: {{ $current->gpsTracker->last_error }}</div>@endif</dd>
                            </dl>
                        @else
                            <p class="text-body-secondary mb-0">No position yet.@if ($current->gpsTracker?->last_error) {{ $current->gpsTracker->last_error }}@endif</p>
                        @endif
                    </x-card>
                @endif
            </div>
        </div>
    @endif
</div>
