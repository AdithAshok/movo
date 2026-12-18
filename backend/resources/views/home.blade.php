<x-layouts::app title="Home">
    <x-page-header :title="'Hello, '.auth()->user()->name" />

    <x-card>
        <x-empty-state title="Nothing assigned yet" icon="calendar">
            Your trips and tasks for {{ app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->name }} will appear here.
        </x-empty-state>
    </x-card>

    <x-button variant="secondary" icon="circle-plus" :href="route('bookings.create')" class="mt-4">A customer asked for a trip? Add an enquiry</x-button>
</x-layouts::app>
