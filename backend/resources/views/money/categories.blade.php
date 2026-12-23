@php use App\Domain\Ledger\Models\MoneyCategory; @endphp
<x-layouts::app title="Income and expense categories">
    <x-page-header title="Income and expense categories">
        <x-slot:description>What bills and income are recorded under. Each posts to its own line in the books, so profit and loss and the report by category follow them.</x-slot:description>
        <x-slot:actions><x-button variant="secondary" icon="chart-pie" :href="route('money.by-category')">Report by category</x-button></x-slot:actions>
    </x-page-header>
    <x-session-status class="mb-3" />
    <x-error-summary class="mb-3" />

    @can('money.manage')
        <x-card title="Add a category" class="mb-4" style="max-width: 720px">
            <form method="POST" action="{{ route('money.categories.store') }}" novalidate class="row g-2 align-items-end">
                @csrf
                <div class="col-sm-6"><x-input name="name" label="Name" required help="e.g. AdBlue, Driver bata, Hotel commission." /></div>
                <div class="col-sm-4">
                    <x-input name="type" label="Type" type="select" required>
                        @foreach (MoneyCategory::TYPES as $value => $label)<option value="{{ $value }}" @selected(old('type', 'expense') === $value)>{{ $label }}</option>@endforeach
                    </x-input>
                </div>
                <div class="col-sm-2 mb-3"><x-button type="submit" icon="plus" class="w-100">Add</x-button></div>
            </form>
        </x-card>
    @endcan

    @foreach (['expense' => 'Expenses', 'income' => 'Income'] as $type => $heading)
        <h2 class="m-day">{{ $heading }}</h2>
        <ul class="m-cards mb-4" style="max-width: 720px">
            @foreach ($categories->where('type', $type) as $category)
                <li class="m-row-card">
                    <details>
                        <summary class="d-flex justify-content-between align-items-center gap-2">
                            <span @class(['fw-medium', 'text-body-tertiary text-decoration-line-through' => $category->archived_at])>{{ $category->name }}</span>
                            <span class="m-sub text-end">{{ $category->account->name }} · {{ $category->account->code }}@if ($category->archived_at) · hidden @endif</span>
                        </summary>
                        @can('money.manage')
                            <form method="POST" action="{{ route('money.categories.update', $category) }}" novalidate class="mt-3">
                                @csrf @method('PUT')
                                <x-input name="name" :id="'name-'.$category->id" label="Name" required :value="$category->name" />
                                <input type="hidden" name="archived" value="0">
                                <x-checkbox name="archived" :id="'archived-'.$category->id" label="Hide it from forms (what is already recorded under it stays)" :checked="(bool) $category->archived_at" />
                                <x-button type="submit" variant="secondary">Save</x-button>
                            </form>
                        @endcan
                    </details>
                </li>
            @endforeach
        </ul>
    @endforeach
</x-layouts::app>
