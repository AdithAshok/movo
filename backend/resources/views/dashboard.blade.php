@php
    $current = app(\App\Domain\Tenancy\CurrentOrganization::class);
@endphp

<x-layouts::app title="Dashboard">
    {{-- Phones open on the Today screen: approvals first, then what is running and coming. The figures load when opened. --}}
    <div class="d-lg-none">@include('partials.today-head')</div>
    <div class="d-none d-lg-block">
        <x-page-header title="Dashboard">
            <x-slot:description>{{ $current->get()->name }} · {{ $current->today()->format('l, d M Y') }}</x-slot:description>
        </x-page-header>
    </div>
    <x-session-status class="mb-3" />
    <x-error-summary class="mb-3" />
    @include('partials.push')
    @include('partials.approvals')
    <div class="d-lg-none mb-4">
        @include('partials.today')
        <details class="m-fold mt-4" data-lazy="{{ route('dashboard.figures') }}">
            <summary>Fleet, money, GPS and documents</summary>
            <div class="m-fold-body"><p class="lazy-wait">Loading…</p></div>
        </details>
    </div>
    <div class="d-none d-lg-block" data-lazy="{{ route('dashboard.figures') }}"><p class="lazy-wait">Loading the figures…</p></div>
</x-layouts::app>
