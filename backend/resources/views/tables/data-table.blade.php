{{-- Shared view for every App\Livewire\DataTable\DataTable. Hidden columns are kept per browser (localStorage). --}}
@php
    $defaultHidden = collect($columns)->where('hiddenByDefault', true)->pluck('key')->values();
    $from = $rows->firstItem();
    $to = $rows->lastItem();
    $number = fn ($n) => \Illuminate\Support\Number::format($n, locale: 'en_IN');
@endphp
<div x-data="{
        key: 'movo-cols-{{ $tableKey }}',
        hidden: @js($defaultHidden),
        filtersOpen: @js($isFiltered),
        init() { try { const saved = JSON.parse(localStorage.getItem(this.key)); if (Array.isArray(saved)) this.hidden = saved; } catch (e) {} },
        toggle(col) {
            this.hidden = this.hidden.includes(col) ? this.hidden.filter(c => c !== col) : [...this.hidden, col];
            try { localStorage.setItem(this.key, JSON.stringify(this.hidden)); } catch (e) {}
        },
        shown(col) { return ! this.hidden.includes(col); },
    }">
    <div class="d-flex flex-wrap align-items-end gap-2 mb-3 dt-bar">
        @if ($hasSearch)
            <div class="flex-grow-1 dt-search" style="min-width: 180px; max-width: 360px">
                <label for="{{ $tableKey }}-search" class="visually-hidden">Search</label>
                <div class="input-group">
                    <span class="input-group-text" aria-hidden="true"><x-icon name="search" /></span>
                    <input type="search" id="{{ $tableKey }}-search" class="form-control" placeholder="Search" wire:model.live.debounce.300ms="search" autocomplete="off">
                </div>
            </div>
        @endif

        {{-- Phones: filters fold away behind a button; the search stays. --}}
        @if ($filterDefinitions !== [])
            <button type="button" class="btn btn-secondary d-md-none" @click="filtersOpen = ! filtersOpen" :aria-expanded="filtersOpen" aria-controls="{{ $tableKey }}-filters">
                <x-icon name="sliders-horizontal" /> Filters @if ($isFiltered)<span class="badge rounded-pill text-bg-primary">On</span>@endif
            </button>
        @endif
        <div id="{{ $tableKey }}-filters" class="dt-filters d-flex flex-wrap align-items-end gap-2" :class="{ 'is-open': filtersOpen }">
        @foreach ($filterDefinitions as $filter)
            <div>
                <label for="{{ $tableKey }}-filter-{{ $filter->key }}" class="form-label small mb-1">{{ $filter->label }}</label>
                <select id="{{ $tableKey }}-filter-{{ $filter->key }}" class="form-select" wire:model.live="filters.{{ $filter->key }}">
                    <option value="">All</option>
                    @foreach ($filter->options as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        @endforeach

        @if ($isFiltered)
            <x-button variant="ghost" wire:click="clearFilters">Clear</x-button>
        @endif
        </div>

        {{-- Choosing columns and exporting are desk work: not on phones, where rows are cards. --}}
        <div class="ms-auto d-none d-md-flex gap-2">
            <div class="dropdown" wire:ignore>
                <x-button variant="secondary" icon="columns-3" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">Columns</x-button>
                <div class="dropdown-menu dropdown-menu-end p-2" style="min-width: 220px">
                    @foreach ($columns as $column)
                        <div class="form-check dropdown-item-text py-1">
                            <input class="form-check-input" type="checkbox" id="{{ $tableKey }}-col-{{ $column->key }}"
                                   :checked="shown('{{ $column->key }}')" @change="toggle('{{ $column->key }}')">
                            <label class="form-check-label" for="{{ $tableKey }}-col-{{ $column->key }}">{{ $column->label }}</label>
                        </div>
                    @endforeach
                </div>
            </div>
            @if ($canExport)
                <x-button variant="secondary" icon="download" wire:click="export" wire:loading.attr="disabled" wire:target="export">Export CSV</x-button>
            @endif
        </div>
    </div>

    <x-card flush>
        <div class="table-responsive" wire:loading.class="opacity-50" wire:target="search,filters,sortBy,perPage,gotoPage,nextPage,previousPage,clearFilters">
            <table class="table table-hover align-middle table-cards">
                <thead>
                    <tr>
                        @foreach ($columns as $column)
                            <th scope="col" x-show="shown('{{ $column->key }}')" @class(['text-end' => $column->numeric])
                                @if ($column->sortColumn) aria-sort="{{ $sortKey === $column->key ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : 'none' }}" @endif>
                                @if ($column->sortColumn)
                                    <button type="button" class="btn btn-link p-0 text-reset fw-medium text-decoration-none d-inline-flex align-items-center gap-1" wire:click="sortBy('{{ $column->key }}')">
                                        {{ $column->label }}
                                        <x-icon :name="$sortKey === $column->key ? ($sortDirection === 'asc' ? 'arrow-up' : 'arrow-down') : 'arrow-up-down'" class="text-body-tertiary" />
                                    </button>
                                @else
                                    {{ $column->label }}
                                @endif
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr wire:key="row-{{ $row->getKey() }}">
                            @foreach ($columns as $column)
                                <td x-show="shown('{{ $column->key }}')" data-label="{{ $column->label }}" @class(['num' => $column->numeric])>{{ $column->value($row) }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($columns) }}" class="p-0">
                                @if ($isFiltered)
                                    <x-empty-state title="No matches" icon="search">
                                        Nothing matches your search or filters.
                                        <x-slot:action><x-button variant="secondary" wire:click="clearFilters">Clear search and filters</x-button></x-slot:action>
                                    </x-empty-state>
                                @else
                                    <x-empty-state :title="$emptyTitle">{{ $emptyText }}</x-empty-state>
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-card>

    @if ($rows->total() > 0)
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3">
            <p class="small text-body-secondary mb-0" aria-live="polite">Showing {{ $number($from) }}–{{ $number($to) }} of {{ $number($rows->total()) }}</p>
            <div class="d-flex align-items-center gap-3">
                <div class="d-flex align-items-center gap-2">
                    <label for="{{ $tableKey }}-per-page" class="small text-body-secondary text-nowrap">Rows per page</label>
                    <select id="{{ $tableKey }}-per-page" class="form-select form-select-sm" wire:model.live="perPage" style="width: auto">
                        @foreach (\App\Livewire\DataTable\DataTable::PAGE_SIZES as $size)<option value="{{ $size }}">{{ $size }}</option>@endforeach
                    </select>
                </div>
                {{ $rows->links() }}
            </div>
        </div>
    @endif
</div>
