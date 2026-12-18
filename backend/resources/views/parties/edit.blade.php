<x-layouts::app :title="'Edit '.$party->name">
    <x-page-header :title="'Edit '.$party->name" />

    <form method="POST" action="{{ route('parties.update', $party) }}" novalidate>
        @csrf
        @method('PUT')
        @include('parties._form')
        <div class="d-flex gap-2">
            <x-button type="submit">Save changes</x-button>
            <x-button variant="secondary" :href="route('parties.show', $party)">Cancel</x-button>
        </div>
    </form>
</x-layouts::app>
