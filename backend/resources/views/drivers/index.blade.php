<x-layouts::app title="Drivers">
    <x-page-header title="Drivers">
        @can('drivers.manage')
            <x-slot:actions><x-button icon="plus" :href="route('drivers.create')">Add driver</x-button></x-slot:actions>
        @endcan
    </x-page-header>

    <livewire:people.driver-table />
</x-layouts::app>
