{{-- Public live trip page for passengers (no sign-in). Needs $share, $organization, $state, $points, $last. --}}
@php
    use App\Domain\Identity\Phone;
    $duty = $share->duty;
    $booking = $duty->booking;
    $timezone = \App\Domain\Telemetry\Track::timezone();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="strict-origin">
    @include('layouts.partials.head', ['title' => $state === 'ended' ? 'Trip ended' : 'Live trip'])
    @if ($state !== 'ended')@vite('resources/js/route-map.js')@endif
</head>
<body>
    <main id="main" class="container py-4" style="max-width: 720px">
        <p class="text-body-secondary mb-1">{{ $organization->name }}</p>
        @if ($state === 'ended')
            <h1 class="h2">This trip has ended</h1>
            <p class="text-body-secondary mb-0">The vehicle's location is no longer shared. Thank you for travelling with us.</p>
        @else
            <div data-share-refresh="{{ route('track.data', request()->route('token')) }}" data-state="{{ $state }}">
                <h1 class="h2 mb-2">{{ $state === 'live' ? 'Your trip is on the way' : 'Your trip' }}</h1>
                @php
                    $accepted = $duty->status !== \App\Domain\Operations\Enums\DutyStatus::Assigned;
                    $steps = [['Booked', true], ['Driver confirmed', $accepted || $state === 'live'], ['On the way', $state === 'live'], ['Trip ended', false]];
                @endphp
                <ol class="trip-steps mb-3" aria-label="Trip status">
                    @foreach ($steps as $i => [$stepLabel, $done])
                        @php $current = $done && ! ($steps[$i + 1][1] ?? false); @endphp
                        <li @class(['done' => $done, 'current' => $current]) @if ($current) aria-current="step" @endif>{{ $stepLabel }}</li>
                    @endforeach
                </ol>
                <p class="mb-3 d-flex flex-wrap align-items-center gap-2" data-share-summary aria-live="polite">@include('track._summary')</p>

                @if ($state === 'live')
                    <div class="card mb-3">
                        <div data-route-map="{{ json_encode(['points' => $points, 'labels' => ['start' => 'Trip start', 'end' => 'The vehicle now']]) }}"
                            style="height: 60vh; min-height: 320px" class="rounded" role="region" aria-label="Map of the trip so far, with the vehicle's latest position."></div>
                    </div>
                @endif

                <div class="card">
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-sm-4 fw-medium text-body-secondary">Vehicle</dt>
                            <dd class="col-sm-8">{{ $duty->vehicle->displayRegistration() }} · {{ $duty->vehicle->title() }}</dd>
                            <dt class="col-sm-4 fw-medium text-body-secondary">Driver</dt>
                            <dd class="col-sm-8">{{ $duty->driver->name }}
                                @if ($share->show_driver_phone && $duty->driver->phone)
                                    · <a href="tel:{{ $duty->driver->phone }}">{{ Phone::display($duty->driver->phone) }}</a>
                                @endif
                            </dd>
                            @if ($booking)
                                <dt class="col-sm-4 fw-medium text-body-secondary">Pickup</dt><dd class="col-sm-8">{{ $booking->pickup_location }}</dd>
                                @if ($booking->drop_location)<dt class="col-sm-4 fw-medium text-body-secondary">Drop</dt><dd class="col-sm-8">{{ $booking->drop_location }}</dd>@endif
                            @endif
                            <dt class="col-sm-4 fw-medium text-body-secondary">{{ $duty->actual_start_at ? 'Started' : 'Planned start' }}</dt>
                            <dd class="col-sm-8 mb-0">{{ ($duty->actual_start_at ?? $duty->planned_start_at)->copy()->timezone($timezone)->format('D d M, g:i a') }}</dd>
                        </dl>
                    </div>
                </div>
                <p class="small text-body-secondary mt-3 mb-0">The position updates about once a minute. This page refreshes by itself and stops showing the vehicle when the trip ends.</p>
            </div>
        @endif
    </main>
    <div id="toasts" class="toast-container position-fixed bottom-0 end-0 p-3"></div>
</body>
</html>
