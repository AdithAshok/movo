<x-layouts::app title="Home">
    <x-page-header :title="'Hello, '.auth()->user()->name" />

    <x-card>
        <x-empty-state title="Nothing assigned yet" icon="calendar">
            Your trips and tasks for {{ app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->name }} will appear here.
        </x-empty-state>
    </x-card>
</x-layouts::app>
