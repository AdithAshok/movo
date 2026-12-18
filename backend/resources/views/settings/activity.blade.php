<x-layouts::app title="Activity">
    <x-page-header title="Activity">
        <x-slot:description>Every recorded change in this business. Entries cannot be edited or deleted.</x-slot:description>
    </x-page-header>

    <livewire:audit.activity-table />
</x-layouts::app>
