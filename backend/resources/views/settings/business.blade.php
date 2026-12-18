@php
    $val = fn (string $field) => old($field, $organization->{$field});
@endphp
<x-layouts::app title="Business profile">
    <x-page-header title="Business profile">
        <x-slot:description>Printed on quotes, invoices, duty slips and reports.</x-slot:description>
    </x-page-header>

    <x-session-status class="mb-4" />
    <x-error-summary class="mb-4" />

    @php $hasLogo = \App\Domain\Tenancy\Logo::path($organization) !== null; @endphp
    <x-card title="Logo" class="mb-4" style="max-width: 720px">
        <div class="d-flex flex-wrap align-items-center gap-4">
            <div class="border rounded d-flex align-items-center justify-content-center bg-white p-2" style="width: 200px; height: 96px">
                @if ($hasLogo)
                    <img src="{{ route('business.logo') }}?v={{ crc32($organization->settings['logo_path']) }}" alt="{{ $organization->name }} logo" style="max-width: 100%; max-height: 100%">
                @else
                    <span class="small text-body-secondary">No logo yet</span>
                @endif
            </div>
            <div class="flex-grow-1">
                <form method="POST" action="{{ route('settings.business.logo') }}" enctype="multipart/form-data" novalidate>
                    @csrf
                    <x-input name="logo" :label="$hasLogo ? 'Replace logo' : 'Upload logo'" type="file" accept="image/png,image/jpeg,image/webp"
                        help="PNG with a transparent background prints best. At least 64 pixels wide, under 2 MB." />
                    <div class="d-flex gap-2">
                        <x-button type="submit" variant="secondary" icon="upload">Save logo</x-button>
                        @if ($hasLogo)
                            <x-button variant="ghost" icon="trash-2" form="remove-logo" type="submit">Remove</x-button>
                        @endif
                    </div>
                </form>
                @if ($hasLogo)
                    <form method="POST" action="{{ route('settings.business.logo.remove') }}" id="remove-logo">@csrf @method('DELETE')</form>
                @endif
            </div>
        </div>
    </x-card>

    <form method="POST" action="{{ route('settings.business.update') }}" novalidate style="max-width: 720px">
        @csrf
        @method('PUT')
        <x-card class="mb-4">
            <x-input name="name" label="Business name" required :value="$val('name')" help="The name customers know you by." />
            <x-input name="legal_name" label="Legal name" :value="$val('legal_name')" help="If different, e.g. the registered company name." />
            <x-input name="address" label="Address" type="textarea" :value="$val('address')" />
            <div class="row">
                <div class="col-md-6"><x-input name="phone" label="Phone" type="tel" inputmode="tel" :value="$val('phone')" /></div>
                <div class="col-md-6"><x-input name="email" label="Email" type="email" :value="$val('email')" /></div>
            </div>
        </x-card>

        <x-card title="GST" class="mb-4">
            <div class="row">
                <div class="col-md-6"><x-input name="gstin" label="GSTIN" :value="$val('gstin')" autocapitalize="characters" help="Leave empty if not registered." /></div>
                <div class="col-md-6">
                    <x-input name="state_code" label="State" type="select" required>
                        @foreach (config('india.states') as $code => $state)
                            <option value="{{ $code }}" @selected((string) $val('state_code') === (string) $code)>{{ $state }}</option>
                        @endforeach
                    </x-input>
                </div>
            </div>
            <input type="hidden" name="gst_registered" value="0">
            <x-checkbox name="gst_registered" label="Charge GST on invoices" switch :checked="(bool) $val('gst_registered')"
                help="Needs a GSTIN. Leave off while the business is not registered." />
        </x-card>

        <x-button type="submit">Save</x-button>
    </form>
</x-layouts::app>
