{{-- The driver's bill form: on a trip (my.duty) or outside one (my.expenses).
     $action: where it posts. $day: null (today) or ['value', 'min'] for "Day paid". $vehicles: outside a trip, the vehicle to pick. --}}
@php $timezone = app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone; @endphp
<form method="POST" action="{{ $action }}" enctype="multipart/form-data" novalidate>
    @csrf
    <x-input name="category" label="What for?" type="select" required>
        <option value="">Choose…</option>
        @foreach (\App\Domain\Ledger\Models\MoneyCategory::options('expense') as $value => $label)
            <option value="{{ $value }}" @selected(old('category') === $value)>{{ $label }}</option>
        @endforeach
    </x-input>
    <x-input name="amount" label="Amount" prefix="₹" inputmode="decimal" class="form-control-lg num" required />
    @if ($day)
        <x-input name="spent_on" label="Day paid" type="date" required :value="old('spent_on', $day['value'])" :min="$day['min']" :max="now($timezone)->toDateString()" />
    @endif
    @isset($vehicles)
        <x-input name="vehicle_id" label="Which vehicle?" type="select" help="Leave empty when it was not for a vehicle.">
            <option value="">No vehicle</option>
            @foreach ($vehicles as $vehicle)
                <option value="{{ $vehicle->id }}" @selected((string) old('vehicle_id', $vehicleId ?? null) === (string) $vehicle->id)>{{ $vehicle->displayRegistration() }}</option>
            @endforeach
        </x-input>
    @endisset
    <x-input name="litres" label="Litres" inputmode="decimal" class="num" help="Only for fuel." />
    <x-checkbox name="full_tank" label="Filled the tank to full" :checked="(bool) old('full_tank')" />
    <fieldset class="mb-3">
        <legend class="form-label fs-6">Who paid?</legend>
        @foreach (['driver' => 'I paid (cash / UPI)', 'office' => 'Company paid (FASTag / card)'] as $value => $label)
            <div class="form-check">
                <input class="form-check-input" type="radio" name="paid_by" id="paid-by-{{ $value }}" value="{{ $value }}" @checked(old('paid_by', 'driver') === $value)>
                <label class="form-check-label" for="paid-by-{{ $value }}">{{ $label }}</label>
            </div>
        @endforeach
    </fieldset>
    {{-- No capture attribute: Android then offers the camera and the gallery. --}}
    <x-input name="receipt[]" id="receipt" label="Photos of the bill" type="file" accept="image/*,application/pdf" multiple
        :error="$errors->first('receipt') ?: $errors->first('receipt.*')" help="Take photos or choose from the gallery. Up to 5. Skip if there is no bill." />
    <x-input name="description" label="Note" help="e.g. Walayar toll, diesel at Angamaly." />
    <x-button type="submit" size="lg" icon="receipt" class="w-100">Send to office</x-button>
</form>
