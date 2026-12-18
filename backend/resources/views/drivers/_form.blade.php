{{-- Shared by create and edit. $driver is a new or existing Driver. --}}
@php
    use App\Support\Money;
    $val = fn (string $field) => old($field, $driver->{$field});
    $date = fn (string $field) => old($field, $driver->{$field}?->format('Y-m-d'));
    $enumVal = fn (string $field) => old($field, $driver->{$field}?->value);
@endphp

<x-error-summary class="mb-4" />

<x-card title="Personal details" class="mb-4">
    <div class="row">
        <div class="col-md-6"><x-input name="name" label="Full name" required :value="$val('name')" autocomplete="off" /></div>
        <div class="col-md-6"><x-input name="phone" label="Mobile number" type="tel" inputmode="tel" required :value="$val('phone')" help="Also used to sign in to the MOVO app." /></div>
        <div class="col-md-6"><x-input name="date_of_birth" label="Date of birth" type="date" :value="$date('date_of_birth')" /></div>
        <div class="col-md-6"><x-input name="joining_date" label="Joining date" type="date" :value="$date('joining_date')" /></div>
        <div class="col-12"><x-input name="address" label="Address" type="textarea" :value="$val('address')" /></div>
        <div class="col-md-6"><x-input name="emergency_contact_name" label="Emergency contact name" :value="$val('emergency_contact_name')" /></div>
        <div class="col-md-6"><x-input name="emergency_contact_phone" label="Emergency contact mobile" type="tel" inputmode="tel" :value="$val('emergency_contact_phone')" /></div>
    </div>
</x-card>

<x-card title="Driving licence" class="mb-4">
    <div class="row">
        <div class="col-md-4"><x-input name="licence_no" label="Licence number" :value="$val('licence_no')" autocapitalize="characters" help="As printed, e.g. KL07 20110012345." /></div>
        <div class="col-md-4"><x-input name="licence_class" label="Vehicle classes" :value="$val('licence_class')" help="e.g. LMV, LMV-TR, HMV." /></div>
        <div class="col-md-4"><x-input name="licence_expiry" label="Valid until" type="date" :value="$date('licence_expiry')" help="For transport (commercial) use." /></div>
    </div>
</x-card>

<x-card title="Work and pay" class="mb-4">
    <div class="row">
        <div class="col-md-4">
            <x-input name="pay_type" label="Paid" type="select">
                <option value="">Not set</option>
                @foreach ($payTypes as $value => $label)<option value="{{ $value }}" @selected($enumVal('pay_type') === $value)>{{ $label }}</option>@endforeach
            </x-input>
        </div>
        <div class="col-md-4"><x-input name="pay_rate" label="Pay rate" prefix="₹" inputmode="decimal" class="text-end num" :value="old('pay_rate', Money::toInput($driver->pay_rate_minor))" help="Per month, day or trip, as chosen." /></div>
        <div class="col-md-4"><x-input name="daily_allowance" label="Daily allowance (bata)" prefix="₹" inputmode="decimal" class="text-end num" :value="old('daily_allowance', Money::toInput($driver->daily_allowance_minor))" /></div>
        <div class="col-md-4">
            <x-input name="status" label="Status" type="select" required help="Only active drivers can be given trips.">
                @foreach ($statuses as $value => $label)<option value="{{ $value }}" @selected($enumVal('status') === $value)>{{ $label }}</option>@endforeach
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
        <div class="col-12"><x-input name="notes" label="Notes" type="textarea" :value="$val('notes')" /></div>
    </div>
</x-card>
