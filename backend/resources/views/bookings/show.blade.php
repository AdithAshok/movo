@php
    use App\Domain\Bookings\Http\QuotationController;
    use App\Domain\Identity\Phone;
    use App\Support\Money;
    $timezone = app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone;
    $status = $booking->status;
    $customer = $booking->customer;
    $at = fn ($value) => $value->copy()->timezone($timezone)->format('D, d M Y, H:i');
    $local = fn ($value) => $value->copy()->timezone($timezone)->format('Y-m-d\TH:i');
    $canReschedule = in_array($status->value, ['enquiry', 'quoted', 'confirmed'], true);
@endphp

<x-layouts::app :title="$booking->number">
    <div class="page-header">
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <h1>{{ $booking->number }}</h1>
                <x-status :tone="$status->tone()" :icon="$status->icon()">{{ $status->label() }}</x-status>
                @if ($booking->schedule_change)<x-status tone="warning" icon="calendar-clock">{{ ucfirst($booking->schedule_change) }}</x-status>@endif
            </div>
            <p class="text-body-secondary mb-0 mt-1">
                @can('parties.view')<a href="{{ route('parties.show', $customer) }}">{{ $customer->name }}</a>@else {{ $customer->name }} @endcan
                @if ($customer->phone) · {{ Phone::display($customer->phone) }}@endif
            </p>
            @if ($customer->phone)<div class="d-flex flex-wrap gap-2 mt-2"><x-contact-buttons :phone="$customer->phone" /></div>@endif
        </div>
        <div class="d-flex flex-wrap gap-2">
            <x-button variant="secondary" icon="route" :href="route('plan', ['from' => $booking->pickup_location, 'to' => $booking->drop_location ?? $booking->pickup_location,
                'stops' => $booking->stops->pluck('place')->implode(PHP_EOL), 'depart' => $booking->pickup_at->copy()->timezone($timezone)->format('Y-m-d\TH:i')])">Plan route</x-button>
        @can('bookings.manage')
                @if ($status->isOpen() || $status->value === 'confirmed')
                    <x-button variant="secondary" icon="pencil" :href="route('bookings.edit', $booking)">Edit</x-button>
                @endif
                @if ($canReschedule)
                    <x-button variant="secondary" icon="calendar-clock" data-bs-toggle="modal" data-bs-target="#reschedule">Change dates</x-button>
                @endif
                @if ($status === \App\Domain\Bookings\Enums\BookingStatus::Confirmed)
                    <form method="POST" action="{{ route('bookings.complete', $booking) }}">@csrf<x-button type="submit" variant="secondary" icon="circle-check">Mark completed</x-button></form>
                @endif
                @if (! in_array($status->value, ['completed', 'cancelled', 'pending', 'rejected'], true))
                    <x-button variant="ghost" icon="circle-x" data-bs-toggle="modal" data-bs-target="#cancel">Cancel booking</x-button>
                @endif
        @endcan
        </div>
    </div>

    <x-session-status class="mb-4" />
    <x-error-summary class="mb-4" />
    @if ($errors->has('booking'))<div class="alert alert-danger" role="alert">{{ $errors->first('booking') }}</div>@endif
    @if ($status->value === 'cancelled')<div class="alert alert-warning" role="status">Cancelled: {{ $booking->cancel_reason }}</div>@endif
    @if ($status->value === 'rejected')
        <div class="alert alert-warning" role="status">Rejected by {{ $booking->reviewer->name ?? 'a reviewer' }}: {{ $booking->cancel_reason }}</div>
    @endif
    @if ($status->value === 'pending')
        <div class="alert alert-warning" role="status">
            <p class="fw-semibold mb-1">Waiting for review</p>
            <p class="mb-0">Sent by {{ $booking->creator->name ?? 'someone' }} on {{ $at($booking->created_at) }}. Check it against the other trips on these dates, then approve or reject it.</p>
            @can('bookings.review')
                <div class="d-flex flex-wrap gap-2 mt-3">
                    <form method="POST" action="{{ route('bookings.approve', $booking) }}">@csrf<x-button type="submit" icon="circle-check">Approve</x-button></form>
                    <x-button variant="secondary" icon="ban" data-bs-toggle="modal" data-bs-target="#reject">Reject</x-button>
                </div>
            @endcan
        </div>
    @endif
    @if ($booking->schedule_change && $booking->previous_pickup_at)
        <div class="alert alert-info" role="status">
            {{ ucfirst($booking->schedule_change) }}: pickup was {{ $at($booking->previous_pickup_at) }}. {{ $booking->schedule_reason }}
        </div>
    @endif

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
                    <dt class="col-sm-4 fw-medium text-body-secondary">Added by</dt><dd class="col-sm-8">{{ $booking->creator->name ?? '—' }}<div class="small text-body-secondary">{{ $at($booking->created_at) }}</div></dd>
                </dl>
                @if ($booking->notes)<hr><p class="mb-0" style="white-space: pre-line">{{ $booking->notes }}</p>@endif
            </x-card>

            @if ($status->isLive())
                <x-card title="Other trips on these dates" flush class="mb-4">
                    @if ($overlaps->isEmpty())
                        <p class="text-body-secondary p-3 mb-0">None. {{ $vehicles->count() }} {{ \Illuminate\Support\Str::plural('vehicle', $vehicles->count()) }} free for these dates.</p>
                    @else
                        <ul class="list-group list-group-flush">
                            @foreach ($overlaps as $other)
                                <li class="list-group-item">
                                    <div class="d-flex flex-wrap justify-content-between gap-2">
                                        <span><a href="{{ route('bookings.show', $other) }}">{{ $other->number }}</a> · {{ $other->customer->name }}</span>
                                        <x-status :tone="$other->status->tone()" :icon="$other->status->icon()">{{ $other->status->label() }}</x-status>
                                    </div>
                                    <div class="small text-body-secondary">{{ $at($other->pickup_at) }} – {{ $at($other->return_at) }}</div>
                                </li>
                            @endforeach
                        </ul>
                        <p @class(['small p-3 mb-0', 'text-danger-emphasis fw-medium' => $taken >= $vehicles->count(), 'text-body-secondary' => $taken < $vehicles->count()])>
                            {{ $taken }} of {{ $vehicles->count() }} {{ \Illuminate\Support\Str::plural('vehicle', $vehicles->count()) }} already taken by confirmed trips on these dates.
                            @if ($taken >= $vehicles->count()) No vehicle is free unless one of them changes. @endif
                        </p>
                    @endif
                </x-card>
            @endif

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
            @include('partners._near', ['partners' => \App\Domain\Parties\Partners::forBooking($booking)])
            @can('bookings.manage')
                @if ($status->isLive() || $booking->followUps->isNotEmpty())
                    <x-card title="Follow-ups" flush class="mb-4">
                        @if ($booking->followUps->isNotEmpty())
                            <ul class="list-group list-group-flush">
                                @foreach ($booking->followUps as $followUp)
                                    @php $late = ! $followUp->done_at && $followUp->due_at->isPast(); @endphp
                                    <li class="list-group-item">
                                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                                            <div>
                                                <span @class(['fw-medium', 'text-danger-emphasis' => $late, 'text-decoration-line-through text-body-secondary' => $followUp->done_at])>{{ $at($followUp->due_at) }}</span>
                                                @if ($late)<x-status tone="danger" icon="clock">Overdue</x-status>@endif
                                                @if ($followUp->done_at)<x-status tone="success" icon="circle-check">Done</x-status>@endif
                                                <div style="white-space: pre-line">{{ $followUp->note }}</div>
                                                <div class="small text-body-secondary">{{ $followUp->author->name ?? 'Someone' }}</div>
                                            </div>
                                            @unless ($followUp->done_at)
                                                <form method="POST" action="{{ route('bookings.follow-ups.done', [$booking, $followUp]) }}">@csrf<x-button type="submit" size="sm" variant="secondary" icon="check">Done</x-button></form>
                                            @endunless
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        @if ($status->isLive())
                            <form method="POST" action="{{ route('bookings.follow-ups.store', $booking) }}" class="p-3 border-top" novalidate>
                                @csrf
                                <div class="row">
                                    <div class="col-md-5"><x-input name="due_at" label="Follow up on" type="datetime-local" required /></div>
                                    <div class="col-md-7"><x-input name="note" label="What to do" required help="e.g. Call back about the Munnar dates." /></div>
                                </div>
                                <x-button type="submit" size="sm" icon="plus">Add follow-up</x-button>
                            </form>
                        @endif
                    </x-card>
                @endif
                @if ($status->isOpen())
                    <x-card :title="$booking->quotations->isEmpty() ? 'Prepare a quote' : 'Revise the quote (new version)'" class="mb-4">
                        <livewire:bookings.quote-builder :booking="$booking" />
                    </x-card>
                @endif
            @endcan
            @can('activity.view')
                <details class="m-fold" data-lazy="{{ route('history.show', ['booking', $booking->id]) }}">
                    <summary>History</summary>
                    <div class="m-fold-body"><p class="lazy-wait">Loading…</p></div>
                </details>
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

        @if ($canReschedule)
            <x-modal id="reschedule" title="Change the trip dates">
                <form method="POST" action="{{ route('bookings.reschedule', $booking) }}" id="reschedule-form" novalidate>
                    @csrf
                    <x-input name="pickup_at" label="New pickup" type="datetime-local" required :value="old('pickup_at', $local($booking->pickup_at))" />
                    <x-input name="return_at" label="New return" type="datetime-local" required :value="old('return_at', $local($booking->return_at))" />
                    <x-input name="schedule_reason" label="Reason" required help="e.g. Customer's flight moved to Friday. MOVO marks the trip postponed or preponed." />
                    @if ($booking->duties->isNotEmpty())
                        <p class="small text-body-secondary mb-0">The assigned vehicle and driver move with the trip. If either is busy on the new dates, nothing changes.</p>
                    @endif
                </form>
                <x-slot:footer>
                    <x-button variant="secondary" data-bs-dismiss="modal">Keep dates</x-button>
                    <x-button type="submit" form="reschedule-form">Change dates</x-button>
                </x-slot:footer>
            </x-modal>
        @endif
    @endcan

    @can('bookings.review')
        @if ($status->value === 'pending')
            <x-modal id="reject" title="Reject this enquiry?">
                <form method="POST" action="{{ route('bookings.reject', $booking) }}" id="reject-form" novalidate>
                    @csrf
                    <x-input name="reject_reason" label="Reason" required help="e.g. Vehicle already booked for these dates. The sender sees this." />
                </form>
                <x-slot:footer>
                    <x-button variant="secondary" data-bs-dismiss="modal">Back</x-button>
                    <x-button type="submit" form="reject-form" variant="danger">Reject enquiry</x-button>
                </x-slot:footer>
            </x-modal>
        @endif
    @endcan
</x-layouts::app>
