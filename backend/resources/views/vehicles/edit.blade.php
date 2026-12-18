<x-layouts::app :title="'Edit '.$vehicle->displayRegistration()">
    <x-page-header :title="'Edit '.$vehicle->displayRegistration()" />

    <form method="POST" action="{{ route('vehicles.update', $vehicle) }}" novalidate>
        @csrf
        @method('PUT')
        @include('vehicles._form')
        <div class="d-flex gap-2">
            <x-button type="submit">Save changes</x-button>
            <x-button variant="secondary" :href="route('vehicles.show', $vehicle)">Cancel</x-button>
        </div>
    </form>
</x-layouts::app>
