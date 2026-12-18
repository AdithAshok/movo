@php
    $providers = config('gps.providers');
    $chosen = old('provider', $tracker?->provider ?? array_key_first($providers));
@endphp
<x-layouts::app :title="'GPS tracker · '.$vehicle->displayRegistration()">
    <x-page-header :title="'GPS tracker for '.$vehicle->displayRegistration()" />
    <x-error-summary class="mb-4" />

    <form method="POST" action="{{ route('gps.settings.update', $vehicle) }}" novalidate style="max-width: 720px">
        @csrf
        @method('PUT')
        <x-card class="mb-4">
            <x-input name="provider" label="GPS company" type="select" required>
                @foreach ($providers as $key => $provider)
                    <option value="{{ $key }}" @selected($chosen === $key)>{{ $provider['label'] }}</option>
                @endforeach
            </x-input>
            <x-input name="credential" :label="$providers[$chosen]['login_label'] ?? 'Login'" required autocomplete="off" autocapitalize="characters"
                :value="old('credential', $tracker?->credential)" :help="$providers[$chosen]['login_help'] ?? null" />
            <input type="hidden" name="is_active" value="0">
            <x-checkbox name="is_active" label="Track this vehicle" switch :checked="(bool) old('is_active', $tracker?->is_active ?? true)"
                help="Turn off to stop asking the GPS company, for example while the tracker is being replaced." />
        </x-card>
        <div class="d-flex flex-wrap gap-2">
            <x-button type="submit" icon="plug">Save and check</x-button>
            <x-button variant="secondary" :href="route('gps.settings')">Cancel</x-button>
            @if ($tracker)
                <x-button variant="ghost" icon="trash-2" form="remove-tracker" type="submit">Remove tracker</x-button>
            @endif
        </div>
    </form>
    @if ($tracker)
        <form method="POST" action="{{ route('gps.settings.destroy', $vehicle) }}" id="remove-tracker">@csrf @method('DELETE')</form>
    @endif
    <p class="small text-body-secondary mt-3" style="max-width: 720px">Saving asks the GPS company for this vehicle's position straight away, so you know at once whether the login works.</p>
</x-layouts::app>
