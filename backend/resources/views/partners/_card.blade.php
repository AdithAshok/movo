{{-- One partner (hotel, homestay, restaurant, workshop…): name, tie-up, call / WhatsApp / map. Needs $partner; km_off / km_along when found near a route. --}}
<li class="m-row-card">
    <div class="d-flex align-items-start gap-2">
        <span class="m-icon-tile {{ ['stay' => 'bg-primary-subtle text-primary-emphasis', 'food' => 'bg-warning-subtle text-warning-emphasis', 'activity' => 'bg-success-subtle text-success-emphasis'][$partner->group()] ?? 'bg-secondary-subtle text-secondary-emphasis' }}" aria-hidden="true"><x-icon :name="$partner->icon()" size="18" /></span>
        <div class="flex-grow-1" style="min-width: 0">
            <p class="fw-semibold mb-0">{{ $partner->name }}
                @if ($partner->has_tie_up)<span class="m-pill bg-success-subtle text-success-emphasis ms-1">Tie-up</span>@endif
                @if ($partner->archived_at)<span class="m-pill bg-secondary-subtle text-secondary-emphasis ms-1">Archived</span>@endif
            </p>
            <p class="m-sub">{{ $partner->typeLabel() }} · {{ $partner->place }}@if ($partner->contact_person) · {{ $partner->contact_person }}@endif
                @if ($partner->getAttribute('km_along') !== null) · {{ number_format($partner->getAttribute('km_along')) }} km into the trip, {{ $partner->getAttribute('km_off') }} km off the road @endif</p>
            @if ($partner->tie_up)<p class="small mb-0 mt-1" style="white-space: pre-line">{{ $partner->tie_up }}</p>@endif
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2 mt-2">
        @if ($partner->phone)
            <x-button size="sm" variant="secondary" icon="phone" :href="'tel:'.$partner->phone" :aria-label="'Call '.$partner->name">Call</x-button>
            @if (str_starts_with($partner->phone, '+91'))
                <x-button size="sm" variant="secondary" icon="message-circle" :href="'https://wa.me/'.ltrim($partner->phone, '+')" target="_blank" rel="noopener" :aria-label="'WhatsApp '.$partner->name">WhatsApp</x-button>
            @endif
        @endif
        @if ($partner->latitude !== null || $partner->address)
            <x-button size="sm" variant="secondary" icon="map-pin" target="_blank" rel="noopener"
                :href="'https://www.google.com/maps/search/?api=1&query='.rawurlencode($partner->latitude !== null ? $partner->latitude.','.$partner->longitude : $partner->name.', '.$partner->address.', '.$partner->place)">Map</x-button>
        @endif
        @if (($editable ?? false) && auth()->user()?->can('parties.manage'))
            <x-button size="sm" variant="ghost" icon="pencil" :href="route('partners.edit', $partner)" :aria-label="'Edit '.$partner->name">Edit</x-button>
        @endif
    </div>
</li>
