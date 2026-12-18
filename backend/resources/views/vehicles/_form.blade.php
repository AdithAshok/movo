{{-- Shared by create and edit. $vehicle is a new or existing Vehicle. --}}
@php
    use App\Support\Money;
    $val = fn (string $field, $default = null) => old($field, $default ?? $vehicle->{$field});
    $enumVal = fn (string $field) => old($field, $vehicle->{$field}?->value);
@endphp

<x-error-summary class="mb-4" />

<x-card title="Vehicle" class="mb-4">
    <div class="row">
        <div class="col-md-4"><x-input name="registration_no" label="Registration number" required :value="old('registration_no', $vehicle->exists ? $vehicle->displayRegistration() : '')" help="As on the RC, e.g. KL 07 AB 1234." autocapitalize="characters" /></div>
        <div class="col-md-4"><x-input name="make" label="Make" required :value="$val('make')" help="e.g. Tata" /></div>
        <div class="col-md-4"><x-input name="model" label="Model" required :value="$val('model')" help="e.g. Winger" /></div>
        <div class="col-md-4"><x-input name="variant" label="Variant" :value="$val('variant')" help="e.g. 9+D, Platinum" /></div>
        <div class="col-md-4"><x-input name="manufacture_year" label="Year of manufacture" type="number" inputmode="numeric" :value="$val('manufacture_year')" /></div>
        <div class="col-md-4"><x-input name="color" label="Colour" :value="$val('color')" /></div>
    </div>
</x-card>

<x-card title="Type and capacity" class="mb-4">
    <div class="row">
        <div class="col-md-4">
            <x-input name="category" label="Type" type="select" required>
                <option value="">Choose…</option>
                @foreach ($categories as $value => $label)<option value="{{ $value }}" @selected($enumVal('category') === $value)>{{ $label }}</option>@endforeach
            </x-input>
        </div>
        <div class="col-md-4"><x-input name="seating_capacity" label="Passenger seats" type="number" inputmode="numeric" required :value="$val('seating_capacity')" help="Not counting the driver (9 for a 9+D)." /></div>
        <div class="col-md-4">
            <x-input name="fuel_type" label="Fuel" type="select" required>
                <option value="">Choose…</option>
                @foreach ($fuels as $value => $label)<option value="{{ $value }}" @selected($enumVal('fuel_type') === $value)>{{ $label }}</option>@endforeach
            </x-input>
        </div>
        <div class="col-md-4"><x-input name="tank_litres" label="Fuel tank (litres)" type="number" inputmode="numeric" :value="$val('tank_litres')" help="Used to flag fuel bills larger than the tank." /></div>
        <div class="col-12">
            <input type="hidden" name="is_ac" value="0">
            <x-checkbox name="is_ac" label="Air-conditioned" switch :checked="(bool) old('is_ac', $vehicle->is_ac)" />
        </div>
    </div>
</x-card>

<x-card title="Ownership and status" class="mb-4">
    <div class="row">
        <div class="col-md-4">
            <x-input name="ownership_type" label="Ownership" type="select" required help="Attached: owned by someone else and run by you.">
                @foreach ($ownerships as $value => $label)<option value="{{ $value }}" @selected($enumVal('ownership_type') === $value)>{{ $label }}</option>@endforeach
            </x-input>
        </div>
        <div class="col-md-4">
            <x-input name="lifecycle_status" label="Status" type="select" required help="Inactive and sold vehicles cannot be assigned to trips.">
                @foreach ($lifecycles as $value => $label)<option value="{{ $value }}" @selected($enumVal('lifecycle_status') === $value)>{{ $label }}</option>@endforeach
            </x-input>
        </div>
        @if ($branches->count() > 1)
            <div class="col-md-4">
                <x-input name="branch_id" label="Branch" type="select">
                    <option value="">All branches</option>
                    @foreach ($branches as $branch)<option value="{{ $branch->id }}" @selected((string) $val('branch_id') === (string) $branch->id)>{{ $branch->name }}</option>@endforeach
                </x-input>
            </div>
        @endif
    </div>
</x-card>

<x-card title="Purchase and identification" class="mb-4">
    <div class="row">
        <div class="col-md-4"><x-input name="purchase_date" label="Purchase date" type="date" :value="old('purchase_date', $vehicle->purchase_date?->format('Y-m-d'))" /></div>
        <div class="col-md-4"><x-input name="purchase_price" label="Purchase price" prefix="₹" inputmode="decimal" class="text-end num" :value="old('purchase_price', Money::toInput($vehicle->purchase_price_minor))" /></div>
        <div class="col-md-4"></div>
        <div class="col-md-4"><x-input name="chassis_no" label="Chassis number" :value="$val('chassis_no')" autocapitalize="characters" /></div>
        <div class="col-md-4"><x-input name="engine_no" label="Engine number" :value="$val('engine_no')" autocapitalize="characters" /></div>
        <div class="col-12"><x-input name="notes" label="Notes" type="textarea" :value="$val('notes')" /></div>
    </div>
</x-card>
