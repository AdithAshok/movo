<x-layouts::app title="Expenses">
    <x-page-header title="Expenses">
        @can('expenses.manage')
            <x-slot:actions>
                @can('money.view')<x-button variant="secondary" icon="tags" :href="route('money.categories')">Categories</x-button>@endcan
                <x-button icon="plus" :href="route('expenses.create')">Record expense</x-button>
            </x-slot:actions>
        @endcan
    </x-page-header>

    <livewire:expenses.expense-table />
</x-layouts::app>
