{{-- Shared by create and edit. $party is a new or existing Party. --}}
@php
    $val = fn (string $field) => old($field, $party->{$field});
@endphp

<x-error-summary class="mb-4" />

<x-card title="Who" class="mb-4">
    <fieldset class="mb-3">
        <legend class="form-label fs-6">This is a</legend>
        @foreach (\App\Domain\Parties\Models\Party::KINDS as $value => $label)
            <div class="form-check form-check-inline">
                <input class="form-check-input" type="radio" name="kind" id="kind-{{ $value }}" value="{{ $value }}" @checked($val('kind') === $value)>
                <label class="form-check-label" for="kind-{{ $value }}">{{ $label }}</label>
            </div>
        @endforeach
    </fieldset>
    <div class="row">
        <div class="col-md-6"><x-input name="name" label="Name" required :value="$val('name')" help="Person's name, or the business name for a company." /></div>
        <div class="col-md-6"><x-input name="contact_person" label="Contact person" :value="$val('contact_person')" help="For companies: who you deal with." /></div>
    </div>
    <fieldset class="mb-1">
        <legend class="form-label fs-6">Role</legend>
        <input type="hidden" name="is_customer" value="0">
        <input type="hidden" name="is_supplier" value="0">
        <x-checkbox name="is_customer" label="Customer: you bill them" :checked="(bool) $val('is_customer')" />
        <x-checkbox name="is_supplier" label="Supplier: you pay them (vehicle owners, other operators, workshops, fuel)" :checked="(bool) $val('is_supplier')" />
        @error('is_supplier')<div class="text-danger-emphasis small mb-3">{{ $message }}</div>@enderror
    </fieldset>
</x-card>

<x-card title="Contact" class="mb-4">
    <div class="row">
        <div class="col-md-6"><x-input name="phone" label="Mobile number" type="tel" inputmode="tel" :value="$val('phone')" /></div>
        <div class="col-md-6"><x-input name="email" label="Email" type="email" :value="$val('email')" help="Quotes and invoices can be sent here." /></div>
        <div class="col-12"><x-input name="address" label="Address" type="textarea" :value="$val('address')" /></div>
    </div>
</x-card>

<x-card title="GST" class="mb-4">
    <div class="row">
        <div class="col-md-6"><x-input name="gstin" label="GSTIN" :value="$val('gstin')" autocapitalize="characters" help="Only for GST-registered businesses. Sets the state automatically." /></div>
        <div class="col-md-6">
            <x-input name="state_code" label="State" type="select" help="Decides whether invoices charge CGST and SGST or IGST.">
                <option value="">Not set</option>
                @foreach (config('india.states') as $code => $state)
                    <option value="{{ $code }}" @selected((string) $val('state_code') === (string) $code)>{{ $state }}</option>
                @endforeach
            </x-input>
        </div>
        <div class="col-12"><x-input name="notes" label="Notes" type="textarea" :value="$val('notes')" /></div>
    </div>
</x-card>
