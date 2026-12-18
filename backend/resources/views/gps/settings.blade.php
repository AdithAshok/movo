@php use App\Domain\Telemetry\Gps; @endphp
<x-layouts::app title="GPS tracking">
    <x-page-header title="GPS tracking">
        <x-slot:description>Connect each vehicle's GPS tracker. Each vehicle can use a different GPS company.</x-slot:description>
    </x-page-header>
    <x-session-status class="mb-4" />

    <x-card flush>
        @if ($vehicles->isEmpty())
            <x-empty-state title="No vehicles yet" icon="bus">Add a vehicle first.</x-empty-state>
        @else
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead><tr><th scope="col">Vehicle</th><th scope="col">GPS company</th><th scope="col">Status</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($vehicles as $vehicle)
                            @php
                                $tracker = $vehicle->gpsTracker;
                                $position = $positions->get($vehicle->id);
                            @endphp
                            <tr>
                                <td class="fw-medium text-nowrap">{{ $vehicle->displayRegistration() }}</td>
                                <td>{{ $tracker?->providerLabel() ?? '—' }}</td>
                                <td>
                                    @if (! $tracker)
                                        <span class="text-body-secondary">Not connected</span>
                                    @elseif (! $tracker->is_active)
                                        <x-status icon="pause">Off</x-status>
                                    @elseif ($tracker->last_error)
                                        <x-status tone="danger" icon="triangle-alert">Not working</x-status><div class="small text-body-secondary">{{ $tracker->last_error }}</div>
                                    @else
                                        @php [$label, $tone, $icon] = Gps::STATES[Gps::state($position)]; @endphp
                                        <x-status :tone="$tone" :icon="$icon">{{ $label }}</x-status>
                                        @if ($position)<div class="small text-body-secondary">Last position {{ $position->fixed_at->diffForHumans() }}</div>@endif
                                    @endif
                                </td>
                                <td class="text-end"><x-button size="sm" variant="secondary" :icon="$tracker ? 'pencil' : 'plus'" :href="route('gps.settings.edit', $vehicle)">{{ $tracker ? 'Change' : 'Connect' }}<span class="visually-hidden"> GPS for {{ $vehicle->displayRegistration() }}</span></x-button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>
    <x-card title="Over-speed" class="mt-4">
        <form method="POST" action="{{ route('gps.settings.limits') }}" class="d-flex flex-wrap align-items-end gap-2">
            @csrf
            @method('PUT')
            <div><x-input name="speed_limit_kmh" label="Count over-speed above (km/h)" type="number" min="20" max="200" :value="\App\Domain\Telemetry\Track::speedLimit()" required /></div>
            <div class="mb-3"><x-button type="submit" variant="secondary">Save</x-button></div>
        </form>
        <p class="small text-body-secondary mb-0">Used by Route history and the GPS report.</p>
    </x-card>
    <p class="small text-body-secondary mt-2">MOVO asks each GPS company for the latest position about once a minute. Your GPS company is not listed? Tell us its name and send its API details.</p>
</x-layouts::app>
