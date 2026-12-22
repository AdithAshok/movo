<x-layouts::app title="Bookings">
    <x-page-header title="Bookings">
        @can('bookings.manage')
            <x-slot:actions><x-button icon="plus" :href="route('bookings.create')">New enquiry</x-button></x-slot:actions>
        @endcan
    </x-page-header>

    @can('duties.view')
        <nav class="m-chips" aria-label="Bookings and trips">
            <a href="{{ route('bookings.index') }}" class="m-chip active" aria-current="page"><x-icon name="book-open" /> Bookings</a>
            <a href="{{ route('trips.index') }}" class="m-chip"><x-icon name="clipboard-check" /> Trips: completed, running</a>
        </nav>
    @endcan

    <livewire:bookings.booking-table />
</x-layouts::app>
