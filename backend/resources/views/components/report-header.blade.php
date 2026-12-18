{{-- Header of a report page: the business's logo and name, the report title and period, and Print.
     Extra buttons go in the "actions" slot; they and the filters (mark them .no-print) are left off the printout. --}}
@props(['title', 'period' => null])
@php
    $organization = app(\App\Domain\Tenancy\CurrentOrganization::class)->get();
    $logo = \App\Domain\Tenancy\Logo::path($organization);
@endphp
<div class="page-header report-header">
    <div class="d-flex align-items-center gap-3">
        @if ($logo)
            <img src="{{ route('business.logo') }}?v={{ crc32($logo) }}" alt="{{ $organization->name }} logo" class="report-logo">
        @endif
        <div>
            <div class="small text-body-secondary">{{ $organization->name }}</div>
            <h1>{{ $title }}</h1>
            @if ($period)<p class="text-body-secondary mb-0 mt-1">{{ $period }}</p>@endif
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2 no-print">
        {{ $actions ?? '' }}
        <x-button variant="secondary" icon="printer" onclick="window.print()">Print</x-button>
    </div>
</div>
