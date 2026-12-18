<x-layouts::app title="Add vehicle">
    <x-page-header title="Add vehicle" />

    <form method="POST" action="{{ route('vehicles.store') }}" novalidate>
        @csrf
        @include('vehicles._form')
        <div class="d-flex gap-2">
            <x-button type="submit">Add vehicle</x-button>
            <x-button variant="secondary" :href="route('vehicles.index')">Cancel</x-button>
        </div>
    </form>
</x-layouts::app>
