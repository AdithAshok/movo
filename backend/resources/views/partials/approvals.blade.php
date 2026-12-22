{{-- "Needs you": everything waiting for this person's decision, on the home screen. Each part by permission. --}}
@php
    use App\Domain\Expenses\Models\Expense;
    use App\Support\Money;
    $user = auth()->user();
    $timezone = app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone;
    $bills = $user->can('expenses.approve')
        ? Expense::with(['duty', 'driver'])->where('status', 'submitted')->oldest('spent_on')->oldest('id')->get() : collect();
    $enquiries = $user->can('bookings.review')
        ? \App\Domain\Bookings\Models\Booking::with(['customer', 'stops', 'creator'])->where('status', 'pending')->orderBy('pickup_at')->get() : collect();
    $checks = $user->can('duties.view')
        ? \App\Domain\Operations\Models\DutyInspection::with('duty.vehicle')->where('problems', '>', 0)->where('created_at', '>', now()->subDays(3))
            ->whereHas('duty', fn ($q) => $q->where('status', 'in_progress'))->latest('id')->get() : collect();
    $total = $bills->count() + $enquiries->count() + $checks->count();
    $moneyAccounts = $bills->contains('paid_by', 'office') ? \App\Domain\Ledger\Models\Account::money()->get() : collect();
@endphp
@if ($user->canAny(['expenses.approve', 'bookings.review']))
    <section class="mb-4" aria-labelledby="needs-you">
        <h2 id="needs-you" class="m-h2 d-flex align-items-center gap-2">Needs your approval
            @if ($total)<span class="badge rounded-pill text-bg-warning">{{ $total }}</span>@endif</h2>
        @if ($total === 0)
            <p class="m-free">Nothing is waiting for you.</p>
        @else
            <ul class="m-cards">
                @foreach ($checks as $check)
                    <li class="m-row-card border-danger-subtle">
                        <a href="{{ route('duties.show', $check->duty) }}" class="d-flex gap-2 text-reset text-decoration-none">
                            <span class="m-icon-tile bg-danger-subtle text-danger-emphasis" aria-hidden="true"><x-icon name="triangle-alert" size="18" /></span>
                            <span style="min-width: 0"><span class="d-block fw-semibold">Vehicle check: {{ implode(', ', $check->problemLabels()) }}</span>
                                <span class="m-sub d-block text-truncate">{{ $check->duty->vehicle->displayRegistration() }} · {{ $check->notes }}</span></span>
                        </a>
                    </li>
                @endforeach
                @foreach ($enquiries as $booking)
                    <li class="m-row-card">
                        <div class="d-flex gap-2">
                            <span class="m-icon-tile bg-warning-subtle text-warning-emphasis" aria-hidden="true"><x-icon name="hourglass" size="18" /></span>
                            <a href="{{ route('bookings.show', $booking) }}" class="text-reset text-decoration-none" style="min-width: 0">
                                <span class="d-block fw-semibold text-truncate">Enquiry: {{ $booking->route() }}</span>
                                <span class="m-sub d-block">{{ $booking->customer->name }} · {{ $booking->pickup_at->copy()->timezone($timezone)->format('D d M, H:i') }}@if ($booking->creator) · from {{ $booking->creator->name }}@endif</span>
                            </a>
                        </div>
                        <div class="d-flex flex-wrap gap-2 mt-2">
                            <form method="POST" action="{{ route('bookings.approve', $booking) }}">@csrf<x-button type="submit" size="sm" icon="circle-check">Approve</x-button></form>
                            <x-button size="sm" variant="secondary" :href="route('bookings.show', $booking)">Check dates, reject</x-button>
                        </div>
                    </li>
                @endforeach
                @foreach ($bills as $bill)
                    @php $late = $bill->duty?->actual_end_at && $bill->created_at->gt($bill->duty->actual_end_at) && $bill->submitted_by === $bill->driver?->user_id; @endphp
                    <li class="m-row-card">
                        <div class="d-flex gap-2">
                            <span class="m-icon-tile bg-primary-subtle text-primary-emphasis" aria-hidden="true"><x-icon name="receipt" size="18" /></span>
                            <a href="{{ route('expenses.show', $bill) }}" class="flex-grow-1 text-reset text-decoration-none" style="min-width: 0">
                                <span class="d-flex justify-content-between gap-2"><span class="fw-semibold">{{ $bill->category->label() }}</span><span class="fw-bold num">{{ Money::format($bill->amount_minor) }}</span></span>
                                <span class="m-sub d-block text-truncate">{{ $bill->driver?->name ?? 'Office' }} · {{ $bill->paid_by === 'driver' ? 'driver paid' : 'office paid' }} · {{ $bill->spent_on->format('d M') }}@if ($bill->duty) · {{ $bill->duty->number }}@endif @if ($bill->description) · {{ $bill->description }}@endif</span>
                            </a>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                            @if ($late)<span class="m-tag">Added after the trip</span>@endif
                            @if ($bill->receipt_path)<a href="{{ route('expenses.receipt', $bill) }}" target="_blank" rel="noopener" class="small"><x-icon name="image" size="14" /> Bill photo</a>@else<span class="small text-body-secondary">No bill photo</span>@endif
                        </div>
                        <form method="POST" action="{{ route('expenses.approve', $bill) }}" class="d-flex flex-wrap align-items-center gap-2 mt-2">
                            @csrf
                            @if ($bill->paid_by === 'office' && ! $bill->paid_from_account_id)
                                <label for="paid-from-{{ $bill->id }}" class="visually-hidden">Paid from</label>
                                <select name="paid_from_account_id" id="paid-from-{{ $bill->id }}" class="form-select form-select-sm w-auto" required>
                                    <option value="">Paid from…</option>
                                    @foreach ($moneyAccounts as $account)<option value="{{ $account->id }}">{{ $account->name }}</option>@endforeach
                                </select>
                            @endif
                            <x-button type="submit" size="sm" icon="circle-check">Approve</x-button>
                            <x-button size="sm" variant="secondary" :href="route('expenses.show', $bill).'#change'">Change or reject</x-button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endif
