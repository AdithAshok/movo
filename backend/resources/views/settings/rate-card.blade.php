@php
    use App\Support\Money;
    $title = $rateCard->exists ? 'Edit rate card' : 'Add rate card';
    $money = fn (string $field) => old(str_replace('_minor', '', $field), Money::toInput($rateCard->{$field}));
@endphp
<x-layouts::app :title="$title">
    <x-page-header :title="$title" />
    <x-error-summary class="mb-4" />

    <form method="POST" action="{{ $rateCard->exists ? route('rate-cards.update', $rateCard) : route('rate-cards.store') }}" novalidate style="max-width: 720px">
        @csrf
        @if ($rateCard->exists) @method('PUT') @endif
        <x-card class="mb-4">
            <div class="row">
                <div class="col-md-6"><x-input name="name" label="Name" required :value="old('name', $rateCard->name)" help="e.g. Winger standard" /></div>
                <div class="col-md-6">
                    <x-input name="vehicle_category" label="For vehicle type" type="select">
                        <option value="">Any</option>
                        @foreach (\App\Domain\Fleet\Enums\VehicleCategory::options() as $value => $label)
                            <option value="{{ $value }}" @selected(old('vehicle_category', $rateCard->vehicle_category) === $value)>{{ $label }}</option>
                        @endforeach
                    </x-input>
                </div>
                <div class="col-md-6">
                    <x-input name="basis" label="Base fare applies" type="select" required>
                        @foreach (\App\Domain\Bookings\Models\RateCard::BASES as $value => $label)
                            <option value="{{ $value }}" @selected(old('basis', $rateCard->basis) === $value)>{{ $label }}</option>
                        @endforeach
                    </x-input>
                </div>
            </div>
            <div class="row">
                <div class="col-md-4"><x-input name="base" label="Base fare" prefix="₹" inputmode="decimal" class="text-end num" required :value="$money('base_minor')" /></div>
                <div class="col-md-4"><x-input name="included_km" label="Includes (km)" type="number" inputmode="numeric" required :value="old('included_km', $rateCard->included_km)" /></div>
                <div class="col-md-4"><x-input name="extra_km" label="Each extra km" prefix="₹" inputmode="decimal" class="text-end num" required :value="$money('extra_km_minor')" /></div>
                <div class="col-md-4"><x-input name="driver_bata" label="Driver bata per day" prefix="₹" inputmode="decimal" class="text-end num" :value="$money('driver_bata_minor')" /></div>
                <div class="col-md-4"><x-input name="night_halt" label="Night halt per night" prefix="₹" inputmode="decimal" class="text-end num" :value="$money('night_halt_minor')" /></div>
            </div>
            <x-input name="notes" label="Notes" type="textarea" :value="old('notes', $rateCard->notes)" />
            <input type="hidden" name="is_active" value="0">
            <x-checkbox name="is_active" label="In use (offered when making a quote)" switch :checked="(bool) old('is_active', $rateCard->is_active)" />
        </x-card>
        <div class="d-flex gap-2">
            <x-button type="submit">Save</x-button>
            <x-button variant="secondary" :href="route('rate-cards.index')">Cancel</x-button>
        </div>
    </form>
</x-layouts::app>
