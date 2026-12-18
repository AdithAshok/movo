<x-layouts::app title="Bookings">
    <x-page-header title="Bookings">
        @can('bookings.manage')
            <x-slot:actions><x-button icon="plus" :href="route('bookings.create')">New enquiry</x-button></x-slot:actions>
        @endcan
    </x-page-header>

    <livewire:bookings.booking-table />
</x-layouts::app>
