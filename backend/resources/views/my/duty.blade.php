@php
    use App\Domain\Operations\Enums\DutyStatus;
    $timezone = app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone;
    $at = fn ($value) => $value?->copy()->timezone($timezone)->format('D d M, H:i');
    $booking = $duty->booking;
    $status = $duty->status;
@endphp

<x-layouts::app :title="$duty->number">
    <a href="{{ route('my.duties') }}" class="d-inline-flex align-items-center gap-1 mb-3"><x-icon name="chevron-left" /> My duties</a>
    <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
        <h1 class="h2 mb-0">{{ $at($duty->planned_start_at) }}</h1>
        <x-status :tone="$status->tone()" :icon="$status->icon()">{{ $status->label() }}</x-status>
    </div>

    <x-session-status class="mb-3" />
    <x-error-summary class="mb-3" />
    @if ($errors->has('duty'))<div class="alert alert-danger" role="alert">{{ $errors->first('duty') }}</div>@endif
    @foreach (\App\Domain\Telemetry\Insights::advice($duty) as $advice)<div class="alert alert-warning fs-5" role="status"><x-icon name="triangle-alert" /> {{ $advice }}</div>@endforeach

    <x-card class="mb-3">
        <dl class="mb-0">
            @if ($booking)
                <dt class="small text-body-secondary fw-normal">Customer</dt>
                <dd class="mb-2">
                    <span class="fw-medium">{{ $booking->customer->name }}</span>
                    @if ($booking->customer->phone)
                        <div class="d-flex flex-wrap gap-2 mt-1"><x-contact-buttons :phone="$booking->customer->phone" /></div>
                    @endif
                </dd>
                <dt class="small text-body-secondary fw-normal">Pickup</dt>
                <dd class="mb-2">{{ $booking->pickup_location }}</dd>
                <dt class="small text-body-secondary fw-normal">Route</dt>
                <dd class="mb-2">{{ $booking->route() }}</dd>
                @if ($booking->passengers)<dt class="small text-body-secondary fw-normal">Passengers</dt><dd class="mb-2">{{ $booking->passengers }}</dd>@endif
                @if ($booking->notes)<dt class="small text-body-secondary fw-normal">Notes from the office</dt><dd class="mb-2" style="white-space: pre-line">{{ $booking->notes }}</dd>@endif
            @endif
            <dt class="small text-body-secondary fw-normal">Vehicle</dt>
            <dd class="mb-2">{{ $duty->vehicle->displayRegistration() }} · {{ $duty->vehicle->title() }}</dd>
            <dt class="small text-body-secondary fw-normal">Until</dt>
            <dd class="mb-0">{{ $at($duty->planned_end_at) }}</dd>
        </dl>
    </x-card>

    @if ($status === DutyStatus::Assigned)
        <form method="POST" action="{{ route('my.duties.accept', $duty) }}">
            @csrf
            <x-button type="submit" size="lg" icon="circle-check" class="w-100">Accept this duty</x-button>
        </form>

    @elseif ($status === DutyStatus::Accepted)
        <x-card title="Start the duty">
            <form method="POST" action="{{ route('my.duties.start', $duty) }}" enctype="multipart/form-data" novalidate>
                @csrf
                <fieldset class="mb-3">
                    <legend class="form-label fs-6">Vehicle check</legend>
                    @error('check')<div class="text-danger-emphasis small mb-2">{{ $message }}</div>@enderror
                    @foreach (config('inspection.items') as $key => $label)
                        <div class="d-flex justify-content-between align-items-center gap-2 py-2 border-bottom">
                            <span id="check-{{ $key }}-label">{{ $label }}</span>
                            <div class="btn-group" role="radiogroup" aria-labelledby="check-{{ $key }}-label">
                                <input type="radio" class="btn-check" name="check[{{ $key }}]" id="check-{{ $key }}-ok" value="ok" @checked(old("check.{$key}", 'ok') === 'ok')>
                                <label class="btn btn-outline-success" for="check-{{ $key }}-ok">OK</label>
                                <input type="radio" class="btn-check" name="check[{{ $key }}]" id="check-{{ $key }}-problem" value="problem" @checked(old("check.{$key}") === 'problem')>
                                <label class="btn btn-outline-danger" for="check-{{ $key }}-problem">Problem</label>
                            </div>
                        </div>
                    @endforeach
                </fieldset>
                <x-input name="check_notes" label="What is the problem?" type="textarea" help="Needed if you marked a problem." />
                <x-input name="reading_km" label="Odometer now (km)" inputmode="numeric" pattern="[0-9]*" class="form-control-lg num" required />
                <x-input name="photo" label="Photo of the odometer" type="file" accept="image/*" capture="environment" required />
                <x-button type="submit" size="lg" icon="navigation" class="w-100">Start duty</x-button>
            </form>
        </x-card>

    @elseif ($status === DutyStatus::InProgress)
        <p class="text-body-secondary">Started {{ $at($duty->actual_start_at) }} at {{ number_format($duty->startReading->reading_km) }} km.</p>
        <x-card title="End the duty">
            <form method="POST" action="{{ route('my.duties.end', $duty) }}" enctype="multipart/form-data" novalidate>
                @csrf
                <x-input name="reading_km" label="Odometer now (km)" inputmode="numeric" pattern="[0-9]*" class="form-control-lg num" required />
                <x-input name="photo" label="Photo of the odometer" type="file" accept="image/*" capture="environment" required />
                <x-input name="customer_ack_name" label="Customer's name" required help="Show the customer the km and ask for their name." />
                <x-input name="remarks" label="Anything the office should know?" type="textarea" />
                <x-button type="submit" size="lg" icon="circle-check" class="w-100">End duty</x-button>
            </form>
        </x-card>

    @elseif ($status === DutyStatus::Completed)
        <x-card>
            <p class="mb-1">Finished {{ $at($duty->actual_end_at) }}.</p>
            <p class="h3 mb-0">{{ number_format((int) $duty->kilometres()) }} km</p>
        </x-card>
    @endif

    <div class="mt-3">@include('gps._share', ['storeRoute' => 'my.duties.share', 'offRoute' => 'my.duties.unshare'])</div>

    @if (in_array($status, [DutyStatus::InProgress, DutyStatus::Completed], true))
        <h2 class="h4 mt-4">Expenses</h2>
        @if ($duty->expenses->isNotEmpty())
            <ul class="list-group mb-3">
                @foreach ($duty->expenses as $expense)
                    <li class="list-group-item">
                        <div class="d-flex justify-content-between align-items-center gap-2">
                            <span>{{ $expense->category->label() }} · <span class="num">{{ \App\Support\Money::format($expense->amount_minor) }}</span></span>
                            <x-status :tone="$expense->status->tone()" :icon="$expense->status->icon()">{{ $expense->status->label() }}</x-status>
                        </div>
                        @if ($expense->reject_reason)<div class="small text-danger-emphasis mt-1">{{ $expense->reject_reason }}</div>@endif
                    </li>
                @endforeach
            </ul>
        @endif
        <details class="card" id="add-expense" @if (request('add') === 'expense' || $errors->hasAny(['category', 'amount', 'litres', 'paid_by', 'receipt'])) open @endif>
            <summary class="card-body fw-medium">Add an expense (toll, fuel, parking…)</summary>
            <div class="card-body pt-0">
                <form method="POST" action="{{ route('my.duties.expenses', $duty) }}" enctype="multipart/form-data" novalidate>
                    @csrf
                    <x-input name="category" label="What for?" type="select" required>
                        <option value="">Choose…</option>
                        @foreach (\App\Domain\Expenses\Enums\ExpenseCategory::options() as $value => $label)
                            <option value="{{ $value }}" @selected(old('category') === $value)>{{ $label }}</option>
                        @endforeach
                    </x-input>
                    <x-input name="amount" label="Amount" prefix="₹" inputmode="decimal" class="form-control-lg num" required />
                    <x-input name="litres" label="Litres" inputmode="decimal" class="num" help="Only for fuel." />
                    <x-checkbox name="full_tank" label="Filled the tank to full" :checked="(bool) old('full_tank')" />
                    <fieldset class="mb-3">
                        <legend class="form-label fs-6">Who paid?</legend>
                        @foreach (['driver' => 'I paid (cash / UPI)', 'office' => 'Company paid (FASTag / card)'] as $value => $label)
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="paid_by" id="paid-by-{{ $value }}" value="{{ $value }}" @checked(old('paid_by', 'driver') === $value)>
                                <label class="form-check-label" for="paid-by-{{ $value }}">{{ $label }}</label>
                            </div>
                        @endforeach
                    </fieldset>
                    <x-input name="receipt" label="Photo of the bill" type="file" accept="image/*" capture="environment" help="Skip if there is no bill." />
                    <x-input name="description" label="Note" help="e.g. Walayar toll." />
                    <x-button type="submit" size="lg" icon="receipt" class="w-100">Send to office</x-button>
                </form>
            </div>
        </details>
    @endif
</x-layouts::app>
