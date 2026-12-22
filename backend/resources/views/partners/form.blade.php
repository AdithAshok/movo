@php $new = ! $partner->exists; $val = fn (string $f) => old($f, $partner->{$f}); @endphp
<x-layouts::app :title="$new ? 'Add hotel or restaurant' : $partner->name">
    <x-page-header :title="$new ? 'Add hotel or restaurant' : 'Edit '.$partner->name" />
    <x-error-summary class="mb-4" />

    <form method="POST" action="{{ $new ? route('partners.store') : route('partners.update', $partner) }}" novalidate class="col-lg-8">
        @csrf
        @unless ($new) @method('PUT') @endunless
        <x-card class="mb-4">
            <fieldset class="mb-3">
                <legend class="form-label fs-6">This is a</legend>
                @foreach (\App\Domain\Parties\Models\Partner::TYPES as $value => $label)
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="radio" name="type" id="type-{{ $value }}" value="{{ $value }}" @checked($val('type') === $value)>
                        <label class="form-check-label" for="type-{{ $value }}">{{ $label }}</label>
                    </div>
                @endforeach
            </fieldset>
            <x-input name="name" label="Name" required :value="$val('name')" />
            <x-input name="place" label="Town or area" required :value="$val('place')" help="As it appears in trip places, e.g. Munnar, Thekkady, Kochi." />
            <x-input name="address" label="Address" type="textarea" :value="$val('address')" help="MOVO finds it on Google Maps, so trip plans show it when the road passes nearby." />
            <div class="row">
                <div class="col-md-6"><x-input name="contact_person" label="Contact person" :value="$val('contact_person')" /></div>
                <div class="col-md-6"><x-input name="phone" label="Phone" type="tel" inputmode="tel" :value="$val('phone')" /></div>
            </div>
            <input type="hidden" name="has_tie_up" value="0">
            <x-checkbox name="has_tie_up" label="We have a tie-up (agreed rates, discount or commission)" :checked="(bool) $val('has_tie_up')" />
            <x-input name="tie_up" label="Rates and terms" type="textarea" :value="$val('tie_up')" help="e.g. Deluxe room ₹2,800 with breakfast; driver room free; 10% commission." />
        </x-card>
        <div class="d-flex flex-wrap gap-2">
            <x-button type="submit">Save</x-button>
            <x-button variant="secondary" :href="route('partners.index')">Cancel</x-button>
        </div>
    </form>
    @unless ($new)
        <form method="POST" action="{{ route('partners.archive', $partner) }}" class="mt-4">@csrf
            <x-button type="submit" variant="ghost" :icon="$partner->archived_at ? 'archive-restore' : 'archive'">{{ $partner->archived_at ? 'Restore' : 'Archive' }}</x-button>
        </form>
    @endunless
</x-layouts::app>
