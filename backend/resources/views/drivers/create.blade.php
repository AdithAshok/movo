<x-layouts::app title="Add driver">
    <x-page-header title="Add driver" />

    <form method="POST" action="{{ route('drivers.store') }}" novalidate>
        @csrf
        @include('drivers._form')
        <div class="d-flex gap-2">
            <x-button type="submit">Add driver</x-button>
            <x-button variant="secondary" :href="route('drivers.index')">Cancel</x-button>
        </div>
    </form>
</x-layouts::app>
