<x-layouts::app title="Expenses">
    <x-page-header title="Expenses">
        @can('expenses.manage')
            <x-slot:actions><x-button icon="plus" :href="route('expenses.create')">Record expense</x-button></x-slot:actions>
        @endcan
    </x-page-header>

    <livewire:expenses.expense-table />
</x-layouts::app>
