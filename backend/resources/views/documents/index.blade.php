<x-layouts::app title="Documents">
    <x-page-header title="Documents">
        <x-slot:description>Every vehicle and driver document, most urgent first: missing, expired, then expiring within 30 days.</x-slot:description>
    </x-page-header>

    <livewire:documents.compliance-table />
</x-layouts::app>
