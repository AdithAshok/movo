@php use App\Domain\Parties\Models\PartnerCategory; @endphp
<x-layouts::app title="Partner categories">
    <x-page-header title="Partner categories">
        <x-slot:description>The kinds of place in Hotels &amp; restaurants. Stays show near night halts on trip plans.</x-slot:description>
        <x-slot:actions><x-button variant="secondary" icon="arrow-left" :href="route('partners.index')">Hotels &amp; restaurants</x-button></x-slot:actions>
    </x-page-header>
    <x-session-status class="mb-3" />
    <x-error-summary class="mb-3" />

    <x-card title="Add a category" class="mb-4" style="max-width: 720px">
        <form method="POST" action="{{ route('partners.categories.store') }}" novalidate class="row g-2 align-items-end">
            @csrf
            <div class="col-sm-6"><x-input name="name" label="Name" required help="e.g. Glamping, Bike rental, Taxi stand." /></div>
            <div class="col-sm-4">
                <x-input name="group" label="Group" type="select" required>
                    @foreach (PartnerCategory::GROUPS as $value => $label)<option value="{{ $value }}" @selected(old('group', 'stay') === $value)>{{ $label }}</option>@endforeach
                </x-input>
            </div>
            <div class="col-sm-2 mb-3"><x-button type="submit" icon="plus" class="w-100">Add</x-button></div>
        </form>
    </x-card>

    @foreach ($categories->groupBy('group') as $group => $list)
        <h2 class="m-day"><x-icon :name="PartnerCategory::ICONS[$group] ?? 'map-pin'" /> {{ PartnerCategory::GROUPS[$group] ?? $group }}</h2>
        <ul class="m-cards mb-3" style="max-width: 720px">
            @foreach ($list as $category)
                <li class="m-row-card">
                    <details>
                        <summary class="d-flex justify-content-between align-items-center gap-2">
                            <span @class(['fw-medium', 'text-body-tertiary text-decoration-line-through' => $category->archived_at])>{{ $category->name }}</span>
                            <span class="m-sub">
                                <a href="{{ route('partners.index', ['type' => $category->key]) }}">{{ $counts[$category->key] ?? 0 }} {{ (int) ($counts[$category->key] ?? 0) === 1 ? 'place' : 'places' }}</a>
                                @if ($category->archived_at) · hidden @endif
                            </span>
                        </summary>
                        <form method="POST" action="{{ route('partners.categories.update', $category) }}" novalidate class="mt-3">
                            @csrf @method('PUT')
                            <x-input name="name" :id="'name-'.$category->id" label="Name" required :value="$category->name" />
                            <x-input name="group" :id="'group-'.$category->id" label="Group" type="select" required>
                                @foreach (PartnerCategory::GROUPS as $value => $label)<option value="{{ $value }}" @selected($category->group === $value)>{{ $label }}</option>@endforeach
                            </x-input>
                            <input type="hidden" name="archived" value="0">
                            <x-checkbox name="archived" :id="'archived-'.$category->id" label="Hide it when adding a place (places that have it keep it)" :checked="(bool) $category->archived_at" />
                            <x-button type="submit" variant="secondary">Save</x-button>
                        </form>
                    </details>
                </li>
            @endforeach
        </ul>
    @endforeach
</x-layouts::app>
