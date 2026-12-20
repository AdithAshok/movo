{{-- The driver's trip card (design: "Today's duty"). Needs $duty and $at (time formatter). --}}
@php
    $booking = $duty->booking;
    $tone = $duty->status->tone() === 'neutral' ? 'secondary' : $duty->status->tone();
@endphp
<section class="m-card mb-3" aria-label="Trip">
    <div class="d-flex justify-content-between align-items-center gap-2">
        <span class="small text-body-secondary num">{{ $booking?->number ?? $duty->number }}</span>
        <span class="m-pill bg-{{ $tone }}-subtle text-{{ $tone }}-emphasis">{{ $duty->status->label() }}</span>
    </div>
    <div>
        <p class="fs-5 fw-bold mb-0">{{ $booking?->route() ?: $duty->vehicle->displayRegistration() }}</p>
        <p class="m-sub fs-6">{{ $at($duty->planned_start_at) }} – {{ $at($duty->planned_end_at) }}</p>
    </div>
    <div class="m-info">
        <div><p>Pickup</p><p>{{ $booking?->pickup_location ?? '—' }}</p></div>
        <div><p>Vehicle</p><p>{{ $duty->vehicle->displayRegistration() }}</p></div>
    </div>
    @if ($booking)
        <div class="d-flex align-items-center justify-content-between gap-2">
            <div style="min-width: 0">
                <p class="m-sub mt-0">Customer</p>
                <p class="fw-semibold mb-0">{{ $booking->customer->name }}@if ($booking->passengers) · {{ $booking->passengers }} {{ Str::plural('guest', $booking->passengers) }}@endif</p>
            </div>
            @if ($booking->customer->phone)
                <div class="d-flex gap-2">
                    <a href="tel:{{ $booking->customer->phone }}" class="m-icon-btn bg-primary-subtle text-primary-emphasis" aria-label="Call {{ $booking->customer->name }}"><x-icon name="phone" size="20" /></a>
                    <a href="https://wa.me/{{ ltrim($booking->customer->phone, '+') }}" target="_blank" rel="noopener" class="m-icon-btn bg-success-subtle text-success-emphasis" aria-label="WhatsApp {{ $booking->customer->name }}"><x-icon name="message-circle" size="20" /></a>
                </div>
            @endif
        </div>
        @if ($booking->notes)
            <div class="small border-top pt-2"><span class="text-body-secondary">Notes from the office</span><div style="white-space: pre-line">{{ $booking->notes }}</div></div>
        @endif
    @endif
</section>
