@php
    use App\Domain\Telemetry\Gps;
    $timezone = app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone;
    $when = fn ($position) => $position->fixed_at->copy()->timezone($timezone)->format('d M, g:i a').' ('.$position->fixed_at->diffForHumans().')';
@endphp
<div wire:poll.30s.visible>
    @if ($vehicles->isEmpty())
        <x-card>
            <x-empty-state title="No GPS trackers yet" icon="map-pin">
                Connect a vehicle's tracker on Settings → GPS tracking to see it here.
                @can('settings.manage')<div class="mt-3"><x-button :href="route('gps.settings')" icon="settings">GPS tracking settings</x-button></div>@endcan
            </x-empty-state>
        </x-card>
    @else
        <div class="row g-4">
            <div class="col-lg-4">
                <x-card flush>
                    <ul class="list-group list-group-flush">
                        @foreach ($vehicles as $vehicle)
                            @php
                                $position = $positions->get($vehicle->id);
                                [$label, $tone, $icon] = Gps::STATES[Gps::state($position)];
                            @endphp
                            <li class="list-group-item p-0">
                                <button type="button" wire:click="$set('selected', {{ $vehicle->id }})" @class(['btn btn-ghost w-100 text-start rounded-0 px-3 py-2', 'active' => $current?->id === $vehicle->id])
                                    @if ($current?->id === $vehicle->id) aria-current="true" @endif>
                                    <span class="d-flex justify-content-between align-items-center gap-2">
                                        <span class="fw-medium">{{ $vehicle->displayRegistration() }}</span>
                                        <x-status :tone="$tone" :icon="$icon">{{ $label }}</x-status>
                                    </span>
                                    <span class="d-block small text-body-secondary">{{ $position ? $position->speed_kmh.' km/h · '.$position->fixed_at->diffForHumans() : 'Waiting for the first position' }}</span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            </div>

            <div class="col-lg-8">
                @php $position = $positions->get($current->id); @endphp
                {{-- Leaflet keeps its own DOM (wire:ignore); each refresh only changes data-fleet, which the map script watches. --}}
                <div id="fleet-map-data" data-fleet="{{ json_encode($fleet) }}" hidden></div>
                <x-card flush class="mb-3">
                    <div wire:ignore data-fleet-map="#fleet-map-data" style="height: min(60vh, 420px); min-height: 280px" class="rounded"
                        role="region" aria-label="Map of all vehicles, coloured by state, with their last two hours. The same vehicles are listed beside it."></div>
                </x-card>
                <x-card :title="$current->displayRegistration()">
                    <x-slot:actions><x-button size="sm" variant="secondary" icon="history" :href="route('gps.history', $current)">Route history</x-button></x-slot:actions>
                    @if ($position)
                        <dl class="row mb-0">
                            <dt class="col-sm-4 fw-medium text-body-secondary">Last position</dt><dd class="col-sm-8">{{ $when($position) }}</dd>
                            <dt class="col-sm-4 fw-medium text-body-secondary">Speed</dt><dd class="col-sm-8 num">{{ $position->speed_kmh }} km/h</dd>
                            <dt class="col-sm-4 fw-medium text-body-secondary">Ignition</dt><dd class="col-sm-8">{{ $position->ignition === null ? 'Not reported' : ($position->ignition ? 'On' : 'Off') }}</dd>
                            <dt class="col-sm-4 fw-medium text-body-secondary">Place</dt>
                            <dd class="col-sm-8"><span class="num">{{ $position->latitude }}, {{ $position->longitude }}</span> · <a href="{{ Gps::mapUrl($position) }}" target="_blank" rel="noopener">Open in Google Maps</a></dd>
                            @foreach ($position->extra ?? [] as $key => $reading)
                                <dt class="col-sm-4 fw-medium text-body-secondary">{{ Str::headline($key) }}</dt><dd class="col-sm-8 num">{{ is_bool($reading) ? ($reading ? 'Yes' : 'No') : $reading }}</dd>
                            @endforeach
                            <dt class="col-sm-4 fw-medium text-body-secondary">Tracker</dt><dd class="col-sm-8 mb-0">{{ $current->gpsTracker->providerLabel() }}@if ($current->gpsTracker->last_error)<div class="small text-danger-emphasis">Last check failed: {{ $current->gpsTracker->last_error }}</div>@endif</dd>
                        </dl>
                    @else
                        <p class="text-body-secondary mb-0">No position yet.@if ($current->gpsTracker->last_error) {{ $current->gpsTracker->last_error }}@endif</p>
                    @endif
                </x-card>
                <p class="small text-body-secondary mt-2 mb-0">A tracker sleeps while the ignition is off, so a parked vehicle shows its last position. Lines are the last two hours; shaded circles are named places.</p>
            </div>
        </div>
    @endif
</div>
