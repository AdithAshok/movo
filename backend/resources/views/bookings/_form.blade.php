{{-- Shared by create and edit. --}}
@php
    $timezone = app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone;
    $local = fn ($value) => $value ? $value->copy()->timezone($timezone)->format('Y-m-d\TH:i') : '';
    $canPick ??= true;   // edit is for people who manage bookings; create says who may see the customer list
@endphp

<x-error-summary class="mb-4" />

<x-card title="Customer" class="mb-4">
    @if ($canPick)
        <x-input name="party_id" label="Customer" type="select" :required="$booking->exists">
            <option value="">{{ $booking->exists ? 'Choose…' : 'Choose an existing customer…' }}</option>
            @foreach ($customers as $customer)
                <option value="{{ $customer->id }}" @selected((string) old('party_id', $booking->party_id) === (string) $customer->id)>
                    {{ $customer->name }}{{ $customer->phone ? ' · '.\App\Domain\Identity\Phone::display($customer->phone) : '' }}
                </option>
            @endforeach
        </x-input>
    @endif
    @unless ($booking->exists)
        @if ($canPick)<p class="small text-body-secondary mb-2">…or a new customer:</p>@endif
        <div class="row">
            <div class="col-md-6"><x-input name="new_customer_name" label="Name" /></div>
            <div class="col-md-6"><x-input name="new_customer_phone" label="Mobile number" type="tel" inputmode="tel" /></div>
        </div>
    @endunless
</x-card>

<x-card title="Trip" class="mb-4">
    <div class="row">
        @if ($booking->status?->value === 'confirmed')
            <p class="col-12 text-body-secondary">{{ $booking->pickup_at->copy()->timezone($timezone)->format('D j M, g:i a') }} to {{ $booking->return_at->copy()->timezone($timezone)->format('D j M, g:i a') }}. Dates change with <a href="{{ route('bookings.show', $booking) }}">Change dates</a> on the booking, so the vehicle and driver move too.</p>
        @else
            <div class="col-md-6"><x-input name="pickup_at" label="Pickup" type="datetime-local" required :value="old('pickup_at', $local($booking->pickup_at))" /></div>
            <div class="col-md-6"><x-input name="return_at" label="Return" type="datetime-local" required :value="old('return_at', $local($booking->return_at))" /></div>
        @endif
        <div class="col-md-6"><x-input name="pickup_location" label="Pickup from" required :value="old('pickup_location', $booking->pickup_location)" help="e.g. Kochi Airport, Terminal 3" /></div>
        <div class="col-md-6"><x-input name="drop_location" label="Drop at" :value="old('drop_location', $booking->drop_location)" help="Leave empty if the same as pickup." /></div>
        <div class="col-12"><x-input name="itinerary" label="Places on the way" type="textarea" :value="old('itinerary', $itinerary)" help="One place per line, in order. e.g. Munnar, Thekkady, Alleppey." /></div>
        <div class="col-md-4"><x-input name="passengers" label="Passengers" type="number" inputmode="numeric" :value="old('passengers', $booking->passengers)" /></div>
        <div class="col-md-4">
            <x-input name="vehicle_category" label="Vehicle type" type="select">
                <option value="">Any</option>
                @foreach (\App\Domain\Fleet\Enums\VehicleCategory::options() as $value => $label)
                    <option value="{{ $value }}" @selected(old('vehicle_category', $booking->vehicle_category) === $value)>{{ $label }}</option>
                @endforeach
            </x-input>
        </div>
        <div class="col-12"><x-input name="notes" label="Notes" type="textarea" :value="old('notes', $booking->notes)" help="Special requests, flight numbers, luggage." /></div>
    </div>
</x-card>
