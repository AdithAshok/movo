@php
    use App\Domain\Bookings\Http\QuotationController;
    use App\Domain\Identity\Phone;
    use App\Support\Money;
    $timezone = app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone;
    $status = $booking->status;
    $customer = $booking->customer;
@endphp

<x-layouts::app :title="$booking->number">
    <div class="page-header">
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <h1>{{ $booking->number }}</h1>
                <x-status :tone="$status->tone()" :icon="$status->icon()">{{ $status->label() }}</x-status>
            </div>
            <p class="text-body-secondary mb-0 mt-1">
                @can('parties.view')<a href="{{ route('parties.show', $customer) }}">{{ $customer->name }}</a>@else {{ $customer->name }} @endcan
                @if ($customer->phone) · {{ Phone::display($customer->phone) }}@endif
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <x-button variant="secondary" icon="route" :href="route('plan', ['from' => $booking->pickup_location, 'to' => $booking->drop_location ?? $booking->pickup_location,
                'stops' => $booking->stops->pluck('place')->implode(PHP_EOL), 'depart' => $booking->pickup_at->copy()->timezone($timezone)->format('Y-m-d\TH:i')])">Plan route</x-button>
        @can('bookings.manage')
                @if ($status->isOpen())
                    <x-button variant="secondary" icon="pencil" :href="route('bookings.edit', $booking)">Edit</x-button>
                @endif
                @if ($status === \App\Domain\Bookings\Enums\BookingStatus::Confirmed)
                    <form method="POST" action="{{ route('bookings.complete', $booking) }}">@csrf<x-button type="submit" variant="secondary" icon="circle-check">Mark completed</x-button></form>
                @endif
                @if (! in_array($status->value, ['completed', 'cancelled'], true))
                    <x-button variant="ghost" icon="circle-x" data-bs-toggle="modal" data-bs-target="#cancel">Cancel booking</x-button>
                @endif
        @endcan
        </div>
    </div>

    <x-session-status class="mb-4" />
    <x-error-summary class="mb-4" />
    @if ($errors->has('booking'))<div class="alert alert-danger" role="alert">{{ $errors->first('booking') }}</div>@endif
    @if ($status->value === 'cancelled')<div class="alert alert-warning" role="status">Cancelled: {{ $booking->cancel_reason }}</div>@endif

    <div class="row g-4">
        <div class="col-lg-5">
            <x-card title="Trip" class="mb-4">
                <dl class="row mb-0">
                    <dt class="col-sm-4 fw-medium text-body-secondary">Pickup</dt><dd class="col-sm-8">{{ $booking->pickup_at->copy()->timezone($timezone)->format('D, d M Y, H:i') }}<div class="small text-body-secondary">{{ $booking->pickup_location }}</div></dd>
                    <dt class="col-sm-4 fw-medium text-body-secondary">Return</dt><dd class="col-sm-8">{{ $booking->return_at->copy()->timezone($timezone)->format('D, d M Y, H:i') }}<div class="small text-body-secondary">{{ $booking->drop_location ?? $booking->pickup_location }}</div></dd>
                    <dt class="col-sm-4 fw-medium text-body-secondary">Days</dt><dd class="col-sm-8">{{ $booking->days($timezone) }}</dd>
                    <dt class="col-sm-4 fw-medium text-body-secondary">Route</dt><dd class="col-sm-8">{{ $booking->route() }}</dd>
                    <dt class="col-sm-4 fw-medium text-body-secondary">Passengers</dt><dd class="col-sm-8">{{ $booking->passengers ?? '—' }}</dd>
                    <dt class="col-sm-4 fw-medium text-body-secondary">Vehicle</dt><dd class="col-sm-8">{{ $booking->vehicle_category ? \App\Domain\Fleet\Enums\VehicleCategory::from($booking->vehicle_category)->label() : 'Any' }}</dd>
                </dl>
                @if ($booking->notes)<hr><p class="mb-0" style="white-space: pre-line">{{ $booking->notes }}</p>@endif
            </x-card>

            @can('billing.view')
                @include('bookings._money')
            @endcan

            <x-card title="Quotes" flush>
                @if ($booking->quotations->isEmpty())
                    <p class="text-body-secondary p-3 mb-0">No quote yet.</p>
                @else
                    <ul class="list-group list-group-flush">
                        @foreach ($booking->quotations as $quotation)
                            <li class="list-group-item">
                                <div class="d-flex flex-wrap justify-content-between gap-2">
                                    <div>
                                        <span class="fw-medium">Quote v{{ $quotation->version }}</span>
                                        @if ($booking->accepted_quotation_id === $quotation->id)<x-status tone="success" icon="circle-check">Accepted</x-status>@endif
                                        <div class="small text-body-secondary">{{ $quotation->author->name ?? 'Someone' }}, {{ $quotation->created_at->timezone($timezone)->format('d M Y, H:i') }}</div>
                                    </div>
                                    <span class="fw-semibold num">{{ Money::format($quotation->total_minor) }}</span>
                                </div>
                                <div class="d-flex flex-wrap gap-2 mt-2">
                                    <x-button variant="secondary" size="sm" icon="file-text" :href="route('bookings.quotations.pdf', [$booking, $quotation])" target="_blank" rel="noopener">PDF</x-button>
                                    @if ($customer->phone)
                                        <a class="btn btn-secondary btn-sm" target="_blank" rel="noopener"
                                           href="https://wa.me/{{ ltrim($customer->phone, '+') }}?text={{ rawurlencode(QuotationController::whatsappText($booking, $quotation, $timezone)) }}">
                                            <x-icon name="message-circle" /> WhatsApp
                                        </a>
                                    @endif
                                    @can('bookings.manage')
                                        @if ($status->isOpen())
                                            <form method="POST" action="{{ route('bookings.confirm', [$booking, $quotation]) }}">@csrf<x-button type="submit" size="sm" icon="circle-check">Customer accepted</x-button></form>
                                        @endif
                                    @endcan
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        </div>

        <div class="col-lg-7">
            @can('duties.view')
                @if (in_array($status->value, ['confirmed', 'completed'], true) || $booking->duties->isNotEmpty())
                    @include('bookings._duties')
                @endif
            @endcan
            @can('bookings.manage')
                @if ($status->isOpen())
                    <x-card :title="$booking->quotations->isEmpty() ? 'Prepare a quote' : 'Revise the quote (new version)'" class="mb-4">
                        <livewire:bookings.quote-builder :booking="$booking" />
                    </x-card>
                @endif
            @endcan
            @can('activity.view')
                <x-card title="History"><x-audit-trail :subject="$booking" /></x-card>
            @endcan
        </div>
    </div>

    @can('bookings.manage')
        <x-modal id="cancel" title="Cancel this booking?">
            <form method="POST" action="{{ route('bookings.cancel', $booking) }}" id="cancel-form" novalidate>
                @csrf
                <x-input name="cancel_reason" label="Reason" required help="e.g. Customer changed plans. Kept in the booking history." />
            </form>
            <x-slot:footer>
                <x-button variant="secondary" data-bs-dismiss="modal">Keep booking</x-button>
                <x-button type="submit" form="cancel-form" variant="danger">Cancel booking</x-button>
            </x-slot:footer>
        </x-modal>
    @endcan
</x-layouts::app>
