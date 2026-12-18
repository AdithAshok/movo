<x-layouts::app :title="'Edit '.$booking->number">
    <x-page-header :title="'Edit '.$booking->number" />

    <form method="POST" action="{{ route('bookings.update', $booking) }}" novalidate>
        @csrf
        @method('PUT')
        @include('bookings._form')
        <div class="d-flex gap-2">
            <x-button type="submit">Save changes</x-button>
            <x-button variant="secondary" :href="route('bookings.show', $booking)">Cancel</x-button>
        </div>
    </form>
</x-layouts::app>
