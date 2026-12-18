<x-layouts::app title="Vehicles">
    <x-page-header title="Vehicles">
        @can('vehicles.manage')
            <x-slot:actions><x-button icon="plus" :href="route('vehicles.create')">Add vehicle</x-button></x-slot:actions>
        @endcan
    </x-page-header>

    <livewire:fleet.vehicle-table />
</x-layouts::app>
