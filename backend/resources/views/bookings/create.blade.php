@php
    $timezone = app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone;
    $reviewed = auth()->user()->can('bookings.review');
@endphp

<x-layouts::app title="New enquiry">
    <x-page-header title="New enquiry">
        @unless ($reviewed)
            <x-slot:description>The office checks it against other trips and approves it.</x-slot:description>
        @endunless
    </x-page-header>
    <x-session-status class="mb-4" />

    <form method="POST" action="{{ route('bookings.store') }}" novalidate>
        @csrf
        @if ($planKm)<input type="hidden" name="plan_km" value="{{ $planKm }}">@endif
        @include('bookings._form')
        <div class="d-flex gap-2">
            <x-button type="submit">{{ $reviewed ? 'Save enquiry' : 'Send enquiry' }}</x-button>
            <x-button variant="secondary" :href="auth()->user()->can('bookings.view') ? route('bookings.index') : route('dashboard')">Cancel</x-button>
        </div>
    </form>

    @if ($mine->isNotEmpty())
        <h2 class="h4 mt-5">Your enquiries</h2>
        <ul class="list-group">
            @foreach ($mine as $enquiry)
                <li class="list-group-item">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <span><span class="fw-medium">{{ $enquiry->number }}</span> · {{ $enquiry->pickup_at->copy()->timezone($timezone)->format('d M Y, H:i') }}</span>
                        <x-status :tone="$enquiry->status->tone()" :icon="$enquiry->status->icon()">{{ $enquiry->status->label() }}</x-status>
                    </div>
                    <div class="small text-body-secondary">{{ $enquiry->pickup_location }}{{ $enquiry->drop_location ? ' → '.$enquiry->drop_location : '' }}</div>
                    @if ($enquiry->status === \App\Domain\Bookings\Enums\BookingStatus::Rejected && $enquiry->cancel_reason)
                        <div class="small text-danger-emphasis mt-1">{{ $enquiry->cancel_reason }}</div>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts::app>
