@php $new = ! $partner->exists; $val = fn (string $f) => old($f, $partner->{$f}); @endphp
<x-layouts::app :title="$new ? 'Add a place' : $partner->name">
    <x-page-header :title="$new ? 'Add a place' : 'Edit '.$partner->name" />
    <x-error-summary class="mb-4" />

    <form method="POST" action="{{ $new ? route('partners.store') : route('partners.update', $partner) }}" novalidate class="col-lg-8">
        @csrf
        @unless ($new) @method('PUT') @endunless
        <x-card class="mb-4">
            <x-input name="type" label="What kind of place?" type="select" required>
                @foreach ($categories->filter(fn ($c) => ! $c->archived_at || $c->key === $partner->type)->groupBy('group') as $group => $list)
                    <optgroup label="{{ \App\Domain\Parties\Models\PartnerCategory::GROUPS[$group] ?? $group }}">
                        @foreach ($list as $category)<option value="{{ $category->key }}" @selected($val('type') === $category->key)>{{ $category->name }}</option>@endforeach
                    </optgroup>
                @endforeach
            </x-input>
            @can('parties.manage')<p class="small text-body-secondary mt-n2">Not in the list? <a href="{{ route('partners.categories') }}">Add a category</a>.</p>@endcan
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
