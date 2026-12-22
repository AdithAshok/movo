{{-- Phone "Today" heading, with the user's own duty first when they also drive. --}}
@php
    use App\Domain\Operations\Enums\DutyStatus;
    $current = app(\App\Domain\Tenancy\CurrentOrganization::class);
    $myDriver = \App\Domain\People\Models\Driver::where('user_id', auth()->id())->whereNull('archived_at')->first();
    $myDuty = $myDriver ? \App\Domain\Operations\Models\Duty::with('booking.stops')->where('driver_id', $myDriver->id)
        ->whereIn('status', [DutyStatus::Assigned, DutyStatus::Accepted, DutyStatus::InProgress])->orderByRaw("status = 'in_progress' desc")->orderBy('planned_start_at')->first() : null;
@endphp
@if ($myDuty)
    <a href="{{ route('my.duties.show', $myDuty) }}" class="m-card mb-3 border-primary">
        <span class="m-eyebrow">{{ $myDuty->status === DutyStatus::InProgress ? 'You are on duty' : 'Your next duty' }}</span>
        <span class="fw-bold">{{ $myDuty->booking?->route() ?? $myDuty->number }}</span>
        <span class="m-sub mt-0">{{ $myDuty->planned_start_at->copy()->timezone($current->get()->timezone)->format('D d M, H:i') }} · Open</span>
    </a>
@endif

<div class="m-head">
    <div>
        <p class="m-eyebrow">{{ $current->get()->name }}</p>
        <h1 class="m-title">Today, {{ $current->today()->format('D d M') }}</h1>
    </div>
    <a href="{{ route('bookings.create') }}" class="m-icon-btn btn btn-primary" aria-label="New enquiry"><x-icon name="plus" size="22" /></a>
</div>
