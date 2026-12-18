<x-layouts::app title="Customers & suppliers">
    <x-page-header title="Customers & suppliers">
        @can('parties.manage')
            <x-slot:actions>
                <x-button variant="secondary" icon="plus" :href="route('parties.create', ['role' => 'supplier'])">Add supplier</x-button>
                <x-button icon="plus" :href="route('parties.create')">Add customer</x-button>
            </x-slot:actions>
        @endcan
    </x-page-header>

    <livewire:parties.party-table />
</x-layouts::app>
