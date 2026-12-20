{{-- Location sharing on the driver's running duty: one tap hands this duty's code to the MOVO app. Needs $duty. --}}
@php
    use App\Domain\Telemetry\PhoneTracking;
    $agreed = PhoneTracking::hasConsent($duty->driver);
    $last = PhoneTracking::lastFor($duty);
    $fresh = $last && $last->fixed_at->gt(now()->subSeconds(PhoneTracking::FRESH_SECONDS));
@endphp
@if (session('phone_link'))
    <section class="m-card mb-3 border-primary" aria-labelledby="share-tap">
        <div>
            <h2 id="share-tap" class="fs-6 fw-bold mb-0">One more tap</h2>
            <p class="m-sub">The MOVO app asks Android for permission, then shares your location until you end the duty.</p>
        </div>
        <a href="{{ session('phone_link') }}" class="btn btn-primary w-100 m-big"><x-icon name="navigation" size="22" /> Turn on sharing on this phone</a>
    </section>
@elseif ($fresh)
    <div class="d-flex align-items-center gap-2 p-3 mb-3 rounded-4 bg-success-subtle text-success-emphasis" role="status">
        <span class="sharing-dot" aria-hidden="true"></span>
        <span class="fw-semibold">Sharing your location</span>
        <span class="small ms-auto">sent {{ $last->fixed_at->diffForHumans(short: true) }} · ±{{ $last->accuracy_m }} m</span>
    </div>
@else
    <section class="m-card mb-3" aria-labelledby="share-off">
        <div>
            <h2 id="share-off" class="fs-6 fw-bold mb-0">Location sharing is off</h2>
            <p class="m-sub">{{ $agreed ? ($last ? 'The phone stopped sending '.$last->fixed_at->diffForHumans().'. Turn it on again.' : 'Turn it on for this duty.') : 'The office asks to see this trip on your phone\'s GPS while you are on duty.' }}</p>
        </div>
        @if ($agreed)
            <form method="POST" action="{{ route('my.duties.phone', $duty) }}">
                @csrf
                <button type="submit" class="btn btn-primary w-100"><x-icon name="navigation" /> Turn on location sharing</button>
            </form>
        @else
            <a href="{{ route('my.location', ['duty' => $duty->id]) }}" class="btn btn-secondary w-100">Read what is shared, and turn it on</a>
        @endif
    </section>
@endif
