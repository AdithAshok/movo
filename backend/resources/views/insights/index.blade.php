@php
    use App\Domain\Telemetry\Insights;
    $findings = Insights::all();
@endphp

<x-layouts::app title="Insights">
    <x-page-header title="Insights">
        <x-slot:description>What the last four weeks of GPS, duties, fuel and service schedules say, worked out by fixed rules. Refreshed every 10 minutes.</x-slot:description>
    </x-page-header>

    @if ($findings === [])
        <x-card><x-empty-state title="Nothing needs attention" icon="circle-check">No rule found anything in the last four weeks. Insights need vehicles with a GPS tracker.</x-empty-state></x-card>
    @else
        <div class="d-grid gap-3">
            @foreach ($findings as $f)
                @php [$label, $tone, $icon] = Insights::SEVERITIES[$f['severity']]; @endphp
                <x-card>
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                        <div>
                            <h2 class="h5 mb-1">{{ $f['title'] }}</h2>
                            <p class="small text-body-secondary mb-0">{{ $f['vehicle'] }}</p>
                        </div>
                        <x-status :tone="$tone" :icon="$icon">{{ $label }}</x-status>
                    </div>
                    <p class="mt-2 mb-0">{{ $f['detail'] }}</p>
                    @if ($f['items'] !== [])
                        <ul class="small mt-2 mb-0">@foreach ($f['items'] as $item)<li>{{ $item }}</li>@endforeach</ul>
                    @endif
                    @if ($f['link'])<a href="{{ $f['link'] }}" class="d-inline-block mt-2">See the details</a>@endif
                </x-card>
            @endforeach
        </div>
    @endif
</x-layouts::app>
