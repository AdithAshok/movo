<x-layouts::app title="Hotels & restaurants">
    <x-page-header title="Hotels & restaurants">
        <x-slot:description>Places we have contacts or tie-ups with. Bookings and trip plans through their town show them.</x-slot:description>
        @can('parties.manage')
            <x-slot:actions>
                <x-button variant="secondary" icon="utensils" :href="route('partners.create', ['type' => 'restaurant'])">Add restaurant</x-button>
                <x-button icon="bed-double" :href="route('partners.create')">Add hotel</x-button>
            </x-slot:actions>
        @endcan
    </x-page-header>
    <x-session-status class="mb-3" />

    <form method="GET" class="mb-3" role="search">
        <label for="partner-q" class="visually-hidden">Search by name or town</label>
        <div class="input-group mb-2">
            <span class="input-group-text" aria-hidden="true"><x-icon name="search" /></span>
            <input type="search" id="partner-q" name="q" value="{{ $q }}" class="form-control" placeholder="Town or name, e.g. Munnar" autocomplete="off">
            @if ($type)<input type="hidden" name="type" value="{{ $type }}">@endif
            <button type="submit" class="btn btn-secondary">Find</button>
        </div>
        <div class="m-chips" role="group" aria-label="Show">
            @foreach (['' => 'All', ...\App\Domain\Parties\Models\Partner::TYPES] as $value => $label)
                <a href="{{ route('partners.index', array_filter(['q' => $q, 'type' => $value])) }}" @class(["m-chip", "active" => (string) $type === (string) $value]) @if ((string) $type === (string) $value) aria-current="true" @endif>{{ $label === 'All' ? 'All' : $label.'s' }}</a>
            @endforeach
        </div>
    </form>

    @if ($partners->isEmpty())
        <x-card><x-empty-state :title="$q ? 'Nothing in '.$q : 'No hotels or restaurants yet'" icon="bed-double">
            Add the hotels and restaurants you send guests to, with the contact person and your tie-up terms. They then show on bookings and trip plans that pass through their town.
        </x-empty-state></x-card>
    @else
        @foreach ($partners->groupBy(fn ($p) => $p->place ?: 'No town') as $town => $group)
            <h2 class="m-day">{{ $town }}</h2>
            <ul class="m-cards">@foreach ($group as $partner)@include('partners._card', ['editable' => true])@endforeach</ul>
        @endforeach
        <div class="mt-3">{{ $partners->links() }}</div>
    @endif
</x-layouts::app>
