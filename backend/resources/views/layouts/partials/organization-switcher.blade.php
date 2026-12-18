@php
    $current = app(\App\Domain\Tenancy\CurrentOrganization::class)->get();
    $others = auth()->user()->organizations()->wherePivot('status', 'active')
        ->whereKeyNot($current?->id)->orderBy('organizations.name')->get(['organizations.id', 'organizations.name']);
@endphp
@if ($current)
    @if ($others->isEmpty())
        <span class="fw-semibold text-truncate px-2" style="max-width: 240px">{{ $current->name }}</span>
    @else
        <div class="dropdown">
            <button type="button" class="btn btn-ghost fw-semibold" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Switch organisation, current: {{ $current->name }}">
                <span class="text-truncate" style="max-width: 200px">{{ $current->name }}</span>
                <x-icon name="chevrons-up-down" />
            </button>
            <ul class="dropdown-menu">
                <li><h2 class="dropdown-header">Switch organisation</h2></li>
                @foreach ($others as $organization)
                    <li>
                        <form method="POST" action="{{ route('organizations.switch', $organization) }}">
                            @csrf
                            <button type="submit" class="dropdown-item d-flex align-items-center gap-2"><x-icon name="building-2" /> {{ $organization->name }}</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
@endif
