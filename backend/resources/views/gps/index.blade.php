<x-layouts::app title="Live map">
    <div class="live-map-header"><x-page-header title="Live map">
        <x-slot:description>Where each vehicle with a GPS tracker is now. The page updates itself every half minute.</x-slot:description>
    </x-page-header></div>
    <livewire:telemetry.live-map />
    @vite('resources/js/route-map.js')
</x-layouts::app>
