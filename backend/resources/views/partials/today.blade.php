{{-- Phone "Today" screen for the office: what needs a reply, what is running, what is coming. Each part by permission. --}}
@php
    use App\Domain\Bookings\Models\Booking;
    use App\Domain\Operations\Enums\DutyStatus;
    use App\Domain\Operations\Models\Duty;
    use App\Domain\Telemetry\Gps;
    $user = auth()->user();
    $current = app(\App\Domain\Tenancy\CurrentOrganization::class);
    $timezone = $current->get()->timezone;
    $bs = fn (string $tone) => $tone === 'neutral' ? 'secondary' : $tone;   // MOVO tone → Bootstrap colour name
    $shortNumber = fn (string $number) => Str::afterLast($number, '/');

    $toReview = $user->can('bookings.review') ? Booking::where('status', 'pending')->count() : null;
    $overdue = $user->can('bookings.manage') ? \App\Domain\Bookings\Models\BookingFollowUp::whereNull('done_at')->where('due_at', '<', now())->count() : null;

    $running = $user->can('duties.view')
        ? Duty::with(['vehicle', 'driver', 'booking.stops'])->where('status', DutyStatus::InProgress)->orderBy('planned_start_at')->get() : collect();
    $positions = $user->can('gps.view') && $running->isNotEmpty() ? Gps::latest($running->pluck('vehicle_id')->all()) : collect();

    $comingUp = collect();
    if ($user->can('bookings.view')) {
        $live = Booking::with(['customer', 'stops', 'duties' => fn ($q) => $q->where('status', '!=', 'cancelled')->with('driver')])
            ->whereIn('status', \App\Domain\Bookings\Enums\BookingStatus::liveValues())
            ->where('return_at', '>', now())->where('pickup_at', '<', $current->today()->addDays(9)->utc())->orderBy('pickup_at')->get();
        $fleet = \App\Domain\Fleet\Models\Vehicle::whereNull('archived_at')->where('lifecycle_status', 'active')->count();
        $comingUp = $live->filter(fn ($b) => $b->pickup_at->isFuture())->take(5)->map(function ($b) use ($live, $fleet) {
            // More trips at the same time than vehicles: one has to move or go to a partner.
            $b->clash = $live->filter(fn ($o) => $o->pickup_at->lt($b->return_at) && $o->return_at->gt($b->pickup_at))->count() > $fleet;

            return $b;
        });
    }

    $document = $user->can('documents.view') ? (new \App\Domain\Reports\FleetOverview($current->today()))->needsAttention(1)->first() : null;
    $toCollect = $user->can('money.view') ? \App\Domain\Reports\Finance::position()['customers_owe'] : null;
@endphp

@php
    // An owner or manager who also drives sees their own trip first.
    $myDriver = \App\Domain\People\Models\Driver::where('user_id', $user->id)->whereNull('archived_at')->first();
    $myDuty = $myDriver ? Duty::with('booking.stops')->where('driver_id', $myDriver->id)
        ->whereIn('status', [DutyStatus::Assigned, DutyStatus::Accepted, DutyStatus::InProgress])->orderByRaw("status = 'in_progress' desc")->orderBy('planned_start_at')->first() : null;
@endphp
@if ($myDuty)
    <a href="{{ route('my.duties.show', $myDuty) }}" class="m-card mb-3 border-primary">
        <span class="m-eyebrow">{{ $myDuty->status === DutyStatus::InProgress ? 'You are on duty' : 'Your next duty' }}</span>
        <span class="fw-bold">{{ $myDuty->booking?->route() ?? $myDuty->number }}</span>
        <span class="m-sub mt-0">{{ $myDuty->planned_start_at->copy()->timezone($timezone)->format('D d M, H:i') }} · Open</span>
    </a>
@endif

<div class="m-head">
    <div>
        <p class="m-eyebrow">{{ $current->get()->name }}</p>
        <h1 class="m-title">Today, {{ $current->today()->format('D d M') }}</h1>
    </div>
    <a href="{{ route('bookings.create') }}" class="m-icon-btn btn btn-primary" aria-label="New enquiry"><x-icon name="plus" size="22" /></a>
</div>

@if ($toReview !== null || $overdue !== null)
    <div class="m-tiles">
        @if ($toReview !== null)
            <a href="{{ route('bookings.index', ['filters' => ['status' => 'pending']]) }}" @class(['m-tile', $toReview ? 'bg-warning-subtle text-warning-emphasis' : 'bg-body-tertiary text-body-secondary'])>
                <p class="m-tile-value">{{ $toReview }}</p><p class="m-tile-label">{{ Str::plural('Enquiry', $toReview) }} to review</p>
            </a>
        @endif
        @if ($overdue !== null)
            <a href="#follow-ups" @class(['m-tile', $overdue ? 'bg-danger-subtle text-danger-emphasis' : 'bg-body-tertiary text-body-secondary'])>
                <p class="m-tile-value">{{ $overdue }}</p><p class="m-tile-label">{{ Str::plural('Follow-up', $overdue) }} overdue</p>
            </a>
        @endif
    </div>
@endif

@can('duties.view')
    <h2 class="m-h2">Running now</h2>
    <div id="running-now" data-refresh="30">
    @forelse ($running as $duty)
        @php
            $position = $positions->get($duty->vehicle_id);
            [$label, $tone] = Gps::STATES[Gps::state($position)];
        @endphp
        <a href="{{ $user->can('gps.view') ? route('gps.index', ['vehicle' => $duty->vehicle_id]) : route('duties.show', $duty) }}" class="m-card mb-2">
            <div class="d-flex align-items-center justify-content-between gap-2">
                <div style="min-width: 0">
                    <p class="fw-bold mb-0">{{ $duty->vehicle->displayRegistration() }}@if ($duty->vehicle->model) · {{ $duty->vehicle->model }}@endif</p>
                    <p class="m-sub text-truncate">{{ $duty->driver->name }} · {{ $duty->booking ? $shortNumber($duty->booking->number).' '.$duty->booking->route() : $duty->number }}</p>
                </div>
                @if ($user->can('gps.view'))
                    <span class="m-pill bg-{{ $bs($tone) }}-subtle text-{{ $bs($tone) }}-emphasis">{{ $label }}@if ($position && $label === 'Moving') {{ $position->speed_kmh }} km/h @endif</span>
                @endif
            </div>
            @if ($position)
                @if ($where = \App\Domain\Telemetry\Maps::placeName($position->latitude, $position->longitude))<p class="m-sub text-truncate"><x-icon name="map-pin" size="14" /> {{ $where }}</p>@endif
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <span class="m-tag">Tracker · <span data-ago="{{ $position->fixed_at->timestamp }}">{{ $position->fixed_at->diffForHumans(short: true) }}</span></span>
                </div>
            @endif
        </a>
    @empty
        <p class="m-free">No vehicle is on a trip right now.</p>
    @endforelse
    </div>
@endcan

@can('bookings.view')
    <h2 class="m-h2">Coming up</h2>
    @if ($comingUp->isEmpty())
        <p class="m-free">No trips in the next week.</p>
    @else
        <ul class="m-list">
            @foreach ($comingUp as $booking)
                @php
                    $pickup = $booking->pickup_at->copy()->timezone($timezone);
                    $duty = $booking->duties->first();
                    $problem = $booking->clash ? 'no vehicle free' : ($duty ? $duty->driver->name : ($booking->status->value === 'confirmed' ? 'vehicle not set' : null));
                @endphp
                <li>
                    <a href="{{ route('bookings.show', $booking) }}">
                        <span class="m-date"><small>{{ $pickup->format('D') }}</small><strong>{{ $pickup->format('j') }}</strong></span>
                        <span class="flex-grow-1" style="min-width: 0">
                            <span class="d-block fw-semibold text-truncate">{{ $booking->route() }} · {{ $booking->customer->name }}</span>
                            <span class="d-block m-sub">{{ $booking->status->label() }} · {{ $pickup->format('H:i') }}@if ($problem) · {{ $problem }}@endif</span>
                        </span>
                        @if ($booking->clash)
                            <span class="m-pill bg-danger-subtle text-danger-emphasis">Clash</span>
                        @else
                            <x-icon name="chevron-right" class="text-body-tertiary" />
                        @endif
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
@endcan

@if ($document || $toCollect !== null)
    <div class="m-tiles mt-3">
        @if ($document)
            @php $status = $document->status(); @endphp
            <a href="{{ route('documents.show', $document) }}" class="m-card gap-0">
                <span class="m-eyebrow">Documents</span>
                <span class="fw-bold">{{ $document->label() }}: {{ Str::lower($status->label()) }}</span>
            </a>
        @endif
        @if ($toCollect !== null)
            <a href="{{ route('money.receivables') }}" class="m-card gap-0">
                <span class="m-eyebrow">To collect</span>
                <span class="fw-bold num">{{ \App\Support\Money::format($toCollect) }}</span>
            </a>
        @endif
    </div>
@endif
