<x-layouts::app :title="'Edit '.$driver->name">
    <x-page-header :title="'Edit '.$driver->name" />

    <form method="POST" action="{{ route('drivers.update', $driver) }}" novalidate>
        @csrf
        @method('PUT')
        @include('drivers._form')
        <div class="d-flex gap-2">
            <x-button type="submit">Save changes</x-button>
            <x-button variant="secondary" :href="route('drivers.show', $driver)">Cancel</x-button>
        </div>
    </form>
</x-layouts::app>
