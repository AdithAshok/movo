<x-layouts::app title="Hotels & restaurants">
    <x-page-header title="Hotels & restaurants">
        <x-slot:description>Stays, food, things to do and help for the vehicle that we have contacts or tie-ups with. Bookings and trip plans through their town show them.</x-slot:description>
        @can('parties.manage')
            <x-slot:actions>
                <x-button variant="secondary" icon="tags" :href="route('partners.categories')">Categories</x-button>
                <x-button icon="plus" :href="route('partners.create', array_filter(['type' => $type?->key]))">Add a place</x-button>
            </x-slot:actions>
        @endcan
    </x-page-header>
    <x-session-status class="mb-3" />

    <form method="GET" class="mb-3" role="search">
        <label for="partner-q" class="visually-hidden">Search by name or town</label>
        <div class="input-group mb-2">
            <span class="input-group-text" aria-hidden="true"><x-icon name="search" /></span>
            <input type="search" id="partner-q" name="q" value="{{ $q }}" class="form-control" placeholder="Town or name, e.g. Munnar" autocomplete="off">
            @if ($type)<input type="hidden" name="type" value="{{ $type->key }}">@elseif ($group)<input type="hidden" name="group" value="{{ $group }}">@endif
            <button type="submit" class="btn btn-secondary">Find</button>
        </div>
        <div class="m-chips" role="group" aria-label="Show">
            @foreach (['' => 'All', ...\App\Domain\Parties\Models\PartnerCategory::GROUPS] as $value => $label)
                @php $on = ! $type && (string) $group === (string) $value; @endphp
                <a href="{{ route('partners.index', array_filter(['q' => $q, 'group' => $value])) }}" @class(['m-chip', 'active' => $on]) @if ($on) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
            @if ($type)<span class="m-chip active" aria-current="true">{{ $type->name }}</span>@endif
        </div>
    </form>

    @if ($partners->isEmpty())
        <x-card><x-empty-state :title="$q ? 'Nothing in '.$q : 'Nothing here yet'" icon="bed-double">
            Add the hotels, homestays, houseboats, restaurants and workshops you use, with the contact person and your tie-up terms. They then show on bookings and trip plans that pass through their town.
        </x-empty-state></x-card>
    @else
        @foreach ($partners->groupBy(fn ($p) => $p->place ?: 'No town') as $town => $group)
            <h2 class="m-day">{{ $town }}</h2>
            <ul class="m-cards">@foreach ($group as $partner)@include('partners._card', ['editable' => true])@endforeach</ul>
        @endforeach
        <div class="mt-3">{{ $partners->links() }}</div>
    @endif
</x-layouts::app>
