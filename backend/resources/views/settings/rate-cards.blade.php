@php use App\Support\Money; @endphp
<x-layouts::app title="Rate cards">
    <x-page-header title="Rate cards">
        <x-slot:description>Your tariffs. A quote starts from a rate card and can then be adjusted.</x-slot:description>
        <x-slot:actions><x-button icon="plus" :href="route('rate-cards.create')">Add rate card</x-button></x-slot:actions>
    </x-page-header>

    <x-session-status class="mb-4" />

    <x-card flush>
        @if ($rateCards->isEmpty())
            <x-empty-state title="No rate cards yet" icon="file-text">
                Add your standard tariff, for example ₹4,000 including 100 km and ₹23 per extra km.
                <x-slot:action><x-button icon="plus" :href="route('rate-cards.create')">Add rate card</x-button></x-slot:action>
            </x-empty-state>
        @else
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead><tr><th scope="col">Name</th><th scope="col">Applies</th><th scope="col" class="text-end">Base fare</th><th scope="col" class="text-end">Includes</th><th scope="col" class="text-end">Extra km</th><th scope="col" class="text-end">Bata / day</th><th scope="col" class="text-end">Night halt</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($rateCards as $card)
                            <tr>
                                <td class="fw-medium">{{ $card->name }} @unless ($card->is_active)<x-status icon="pause">Not in use</x-status>@endunless
                                    @if ($card->vehicle_category)<div class="small text-body-secondary">{{ \App\Domain\Fleet\Enums\VehicleCategory::from($card->vehicle_category)->label() }}</div>@endif
                                </td>
                                <td>{{ \App\Domain\Bookings\Models\RateCard::BASES[$card->basis] }}</td>
                                <td class="num">{{ Money::format($card->base_minor) }}</td>
                                <td class="num">{{ $card->included_km }} km</td>
                                <td class="num">{{ Money::format($card->extra_km_minor) }}/km</td>
                                <td class="num">{{ Money::format($card->driver_bata_minor) }}</td>
                                <td class="num">{{ Money::format($card->night_halt_minor) }}</td>
                                <td class="text-end"><x-button variant="ghost" size="sm" :href="route('rate-cards.edit', $card)">Edit<span class="visually-hidden"> {{ $card->name }}</span></x-button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>
</x-layouts::app>
