@php
    use App\Domain\Operations\Enums\DutyStatus;
    $timezone = app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone;
    $at = fn ($value) => $value?->copy()->timezone($timezone)->format('D d M, H:i');
    $booking = $duty->booking;
    $status = $duty->status;
@endphp

<x-layouts::app :title="$duty->number">
    @php
        $hour = now($timezone)->hour;
        $isToday = $duty->planned_start_at->copy()->timezone($timezone)->isToday();
        $heading = match ($status) {
            DutyStatus::Assigned, DutyStatus::Accepted => $isToday ? "Today's duty" : 'Next duty',
            DutyStatus::InProgress => 'On duty',
            DutyStatus::Completed => 'Finished duty',
            default => 'Cancelled duty',
        };
        $problems = collect(old('check', []))->filter(fn ($v) => $v === 'problem')->count();
    @endphp
    <a href="{{ route('my.duties') }}" class="d-inline-flex align-items-center gap-1 mb-2 small"><x-icon name="chevron-left" /> My duties</a>
    <div class="m-head">
        <div>
            <p class="m-eyebrow">{{ $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening') }}, {{ Str::before($duty->driver->name, ' ') }}</p>
            <h1 class="m-title">{{ $heading }}</h1>
        </div>
    </div>

    <x-session-status class="mb-3" />
    @if ($errors->has('duty'))<div class="alert alert-danger" role="alert">{{ $errors->first('duty') }}</div>@endif
    @foreach (\App\Domain\Telemetry\Insights::advice($duty) as $advice)<div class="alert alert-warning fs-5" role="status"><x-icon name="triangle-alert" /> {{ $advice }}</div>@endforeach

    @if ($status === DutyStatus::InProgress)@include('my._sharing')@endif
    @include('my._trip')

    @if ($status === DutyStatus::Assigned)
        <form method="POST" action="{{ route('my.duties.accept', $duty) }}">
            @csrf
            <button type="submit" class="btn btn-primary w-100 m-big"><x-icon name="circle-check" size="22" /> Accept this duty</button>
        </form>

    @elseif ($status === DutyStatus::Accepted)
        <form method="POST" action="{{ route('my.duties.start', $duty) }}" enctype="multipart/form-data" novalidate
            x-data="{ problems: {{ $problems }} }" @change="problems = $el.querySelectorAll('.m-check input[type=checkbox]:not(:checked)').length">
            @csrf
            <section class="m-card mb-3" aria-labelledby="check-title">
                <div>
                    <h2 id="check-title" class="fs-6 fw-bold mb-0">Before you start</h2>
                    <p class="m-sub">Untick anything that is not OK.</p>
                </div>
                @error('check')<div class="text-danger-emphasis small">{{ $message }}</div>@enderror
                <div class="m-checks" role="group" aria-labelledby="check-title">
                    @foreach (config('inspection.items') as $key => $label)
                        <label class="m-check">
                            <input type="hidden" name="check[{{ $key }}]" value="problem">
                            <input type="checkbox" name="check[{{ $key }}]" value="ok" @checked(old("check.{$key}", 'ok') === 'ok')> {{ $label }}
                        </label>
                    @endforeach
                </div>
                <div x-show="problems > 0" @if (! $problems && ! $errors->has('check_notes')) x-cloak @endif>
                    <x-input name="check_notes" label="What is not OK?" type="textarea" help="The office sees this before the trip." />
                </div>
                @include('my._odometer')
            </section>
            <button type="submit" class="btn btn-primary w-100 m-big"><x-icon name="navigation" size="22" /> Start duty</button>
        </form>

    @elseif ($status === DutyStatus::InProgress)
        <form method="POST" action="{{ route('my.duties.end', $duty) }}" enctype="multipart/form-data" novalidate>
            @csrf
            <section class="m-card mb-3" aria-labelledby="end-title">
                <div>
                    <h2 id="end-title" class="fs-6 fw-bold mb-0">End the duty</h2>
                    <p class="m-sub">Started {{ $at($duty->actual_start_at) }} at {{ number_format($duty->startReading->reading_km) }} km.</p>
                </div>
                @include('my._odometer')
                <x-input name="customer_ack_name" label="Customer's name" required help="Show the customer the km and ask for their name." />
                <x-input name="remarks" label="Anything the office should know?" type="textarea" />
            </section>
            <button type="submit" class="btn btn-primary w-100 m-big"><x-icon name="circle-check" size="22" /> End duty</button>
        </form>

    @elseif ($status === DutyStatus::Completed)
        <section class="m-card">
            <p class="m-sub mt-0">Finished {{ $at($duty->actual_end_at) }}</p>
            <p class="m-title mt-0">{{ number_format((int) $duty->kilometres()) }} km</p>
        </section>
    @endif

    <div class="mt-4">@include('gps._share', ['storeRoute' => 'my.duties.share', 'offRoute' => 'my.duties.unshare'])</div>

    @if (in_array($status, [DutyStatus::InProgress, DutyStatus::Completed], true))
        <h2 class="m-h2 mt-4">Expenses</h2>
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
        @if ($status === DutyStatus::Completed)
            <p class="m-free">This trip has ended. Anything to change or add now goes through the office.</p>
        @else
        <details class="card" id="add-expense" @if (request('add') === 'expense' || $errors->hasAny(['category', 'amount', 'litres', 'paid_by', 'receipt', 'receipt.*'])) open @endif>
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
                    {{-- No capture attribute: Android then offers the camera and the gallery. --}}
                    <x-input name="receipt[]" id="receipt" label="Photos of the bill" type="file" accept="image/*,application/pdf" multiple
                        :error="$errors->first('receipt') ?: $errors->first('receipt.*')" help="Take photos or choose from the gallery. Up to 5. Skip if there is no bill." />
                    <x-input name="description" label="Note" help="e.g. Walayar toll." />
                    <x-button type="submit" size="lg" icon="receipt" class="w-100">Send to office</x-button>
                </form>
            </div>
        </details>
        @endif
    @endif
</x-layouts::app>
