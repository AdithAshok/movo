<x-layouts::app :title="$party->is_supplier ? 'Add supplier' : 'Add customer'">
    <x-page-header :title="$party->is_supplier ? 'Add supplier' : 'Add customer'" />

    <form method="POST" action="{{ route('parties.store') }}" novalidate>
        @csrf
        @include('parties._form')
        <div class="d-flex gap-2">
            <x-button type="submit">Save</x-button>
            <x-button variant="secondary" :href="route('parties.index')">Cancel</x-button>
        </div>
    </form>
</x-layouts::app>
