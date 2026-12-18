{{-- Live trip page: the line under the title, refreshed every 30 s. Needs $state and $last. --}}
@php
    use App\Domain\Telemetry\Gps;
    $timezone = \App\Domain\Telemetry\Track::timezone();
@endphp
@if ($state === 'live' && $last)
    @php [$label, $tone, $icon] = Gps::STATES[Gps::state($last)]; @endphp
    <x-status :tone="$tone" :icon="$icon">{{ $label }}</x-status>
    <span class="num">@if ($last->speed_kmh > 0){{ $last->speed_kmh }} km/h · @endif</span>
    <span class="text-body-secondary">Updated {{ $last->fixed_at->copy()->timezone($timezone)->format('g:i a') }} ({{ $last->fixed_at->diffForHumans() }})</span>
    @if ($eta = \App\Domain\Telemetry\Maps::eta($share->duty))
        <span class="fw-medium w-100">About {{ number_format($eta['km']) }} km to go · arriving about {{ $eta['at']->timezone($timezone)->format('g:i a') }}</span>
    @endif
@elseif ($state === 'live')
    <span class="text-body-secondary">The trip has started. Waiting for the first position from the vehicle.</span>
@else
    <span class="text-body-secondary">The trip has not started yet. This page shows the vehicle once the driver starts the trip.</span>
@endif
