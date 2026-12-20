{{-- The driver's notice about sharing their phone's location on duty, with Agree / Not now, or Withdraw. --}}
@php
    $retention = (int) config('gps.retention_days');
    $org = app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->name;
@endphp
<x-layouts::app title="Location sharing">
    @if ($duty)<a href="{{ route('my.duties.show', $duty) }}" class="d-inline-flex align-items-center gap-1 mb-2 small"><x-icon name="chevron-left" /> Back to the duty</a>@endif
    <div class="m-head">
        <div>
            <p class="m-eyebrow">Your phone, on duty</p>
            <h1 class="m-title">Location sharing</h1>
        </div>
        @if ($agreed)<span class="m-pill bg-success-subtle text-success-emphasis">On</span>@else<span class="m-pill bg-body-tertiary text-body-secondary">Off</span>@endif
    </div>
    <x-session-status class="mb-3" />

    @if (request('app') === 'old')
        <div class="alert alert-warning" role="alert">
            <p class="fw-semibold mb-1">Update the MOVO app first</p>
            Sharing needs the new MOVO app on this phone. Ask the office for the latest app file, install it over the old one, then try again.
        </div>
    @endif

    <section class="m-card mb-3" aria-labelledby="notice-title">
        <h2 id="notice-title" class="fs-6 fw-bold mb-0">What {{ $org }} asks</h2>
        <dl class="mb-0">
            <dt class="small text-body-secondary fw-normal">What is shared</dt>
            <dd class="mb-2">Your phone's location (where, how fast, which way, and how exact the phone says it is).</dd>
            <dt class="small text-body-secondary fw-normal">When</dt>
            <dd class="mb-2">Only while you are on duty: from <strong>Start duty</strong> to <strong>End duty</strong>. Never after a duty, never on your days off. A notice shows on your phone the whole time.</dd>
            <dt class="small text-body-secondary fw-normal">Who sees it</dt>
            <dd class="mb-2">The office staff who manage trips, and the passengers of a trip when the office sends them the trip link.</dd>
            <dt class="small text-body-secondary fw-normal">Why</dt>
            <dd class="mb-2">To see where the trip is, tell passengers when you arrive, count the km correctly, and find you fast if something goes wrong.</dd>
            <dt class="small text-body-secondary fw-normal">How long it is kept</dt>
            <dd class="mb-2">{{ $retention }} days, then deleted.</dd>
            <dt class="small text-body-secondary fw-normal">You can stop it</dt>
            <dd class="mb-0">Any time, here (Me → Location sharing). The office then sees "Phone sharing off". It is never held against you, and your duties and pay do not change.</dd>
        </dl>
    </section>

    <section class="m-card mb-3" aria-labelledby="android-title">
        <h2 id="android-title" class="fs-6 fw-bold mb-0">Your phone will ask three things</h2>
        <ol class="mb-0 ps-3">
            <li class="mb-1"><strong>Notifications:</strong> Allow. The notice that sharing is on.</li>
            <li class="mb-1"><strong>Location:</strong> choose <strong>"While using the app"</strong> and keep <strong>Precise</strong> on. Never "Allow all the time": it is not needed.</li>
            <li><strong>Battery:</strong> Allow MOVO to run in the background, so the phone does not stop it mid-trip.</li>
        </ol>
        <p class="small text-body-secondary mb-0">Xiaomi, Vivo, Oppo and Realme phones also need: Settings → Apps → MOVO → <strong>Autostart on</strong> and Battery saver <strong>No restrictions</strong>.</p>
    </section>

    @if ($agreed)
        <p class="text-body-secondary">You agreed on {{ $driver->location_consent_at->timezone(app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone)->format('d M Y, g:i a') }}.</p>
        <form method="POST" action="{{ route('my.location.withdraw') }}" onsubmit="return confirm('Stop sharing your location on duty?')">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-secondary w-100 m-big">Stop sharing my location</button>
        </form>
    @else
        <form method="POST" action="{{ route('my.location.consent') }}">
            @csrf
            @if ($duty)<input type="hidden" name="duty" value="{{ $duty->id }}">@endif
            <button type="submit" class="btn btn-primary w-100 m-big mb-2"><x-icon name="circle-check" size="22" /> I agree, share it on duty</button>
        </form>
        <a href="{{ $duty ? route('my.duties.show', $duty) : route('my.duties') }}" class="btn btn-ghost w-100">Not now</a>
    @endif
</x-layouts::app>
