{{-- Live location link card. Needs $duty, $storeRoute, $offRoute (route names taking the duty). --}}
@php
    use App\Domain\Telemetry\TripShares;
    $timezone = app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone;
    $active = TripShares::active($duty)->get();
    $shareUrl = session('share_url');
    $waText = 'Track your trip with '.app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->name.' ('.$duty->vehicle->displayRegistration().'): '.$shareUrl;
@endphp
@if (in_array($duty->status, TripShares::SHAREABLE, true) || $shareUrl)
    <x-card title="Live location for passengers" class="mb-4" id="share">
        @error('share')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
        @if ($shareUrl)
            <label for="share-url" class="form-label">Link (shown only now)</label>
            <input id="share-url" type="text" class="form-control mb-2" value="{{ $shareUrl }}" readonly onfocus="this.select()">
            <div class="d-flex flex-wrap gap-2 mb-3">
                <x-button variant="secondary" icon="copy" data-copy="{{ $shareUrl }}">Copy link</x-button>
                <x-button variant="secondary" icon="message-circle" target="_blank" rel="noopener" :href="'https://wa.me/?text='.rawurlencode($waText)">Share on WhatsApp</x-button>
            </div>
        @endif
        @if ($active->isNotEmpty())
            <p class="mb-2">
                <x-status tone="success" icon="radio">Sharing is on</x-status>
                <span class="small text-body-secondary">· {{ $active->count() }} {{ Str::plural('link', $active->count()) }}
                    · opened {{ $active->sum('view_count') }} {{ Str::plural('time', $active->sum('view_count')) }}@if ($last = $active->max('last_viewed_at')), last {{ $last->copy()->timezone($timezone)->format('d M H:i') }}@endif</span>
            </p>
            <form method="POST" action="{{ route($offRoute, $duty) }}" class="mb-3">
                @csrf
                <x-button type="submit" variant="ghost" icon="circle-stop">Turn off sharing</x-button>
            </form>
        @endif
        @if (in_array($duty->status, TripShares::SHAREABLE, true))
            <form method="POST" action="{{ route($storeRoute, $duty) }}">
                @csrf
                <x-checkbox name="show_driver_phone" :id="'show-driver-phone-'.$duty->id" label="Show the driver's phone number on the page" />
                <x-button type="submit" :variant="$active->isEmpty() ? 'primary' : 'secondary'" icon="share-2">{{ $active->isEmpty() ? 'Share live location' : 'Make another link' }}</x-button>
            </form>
            <p class="small text-body-secondary mt-2 mb-0">The page shows the vehicle only while the duty is running, from its start. It stops when the duty ends or sharing is turned off.</p>
        @endif
    </x-card>
@endif
