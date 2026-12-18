<x-layouts::app title="New enquiry">
    <x-page-header title="New enquiry" />

    <form method="POST" action="{{ route('bookings.store') }}" novalidate>
        @csrf
        @if ($planKm)<input type="hidden" name="plan_km" value="{{ $planKm }}">@endif
        @include('bookings._form')
        <div class="d-flex gap-2">
            <x-button type="submit">Save enquiry</x-button>
            <x-button variant="secondary" :href="route('bookings.index')">Cancel</x-button>
        </div>
    </form>
</x-layouts::app>
