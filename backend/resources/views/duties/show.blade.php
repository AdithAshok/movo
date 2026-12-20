@php
    use App\Domain\Identity\Phone;
    use App\Domain\Operations\Enums\DutyStatus;
    $timezone = app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone;
    $at = fn ($value) => $value?->copy()->timezone($timezone)->format('d M Y, H:i');
    $nowLocal = now($timezone)->format('Y-m-d\TH:i');
    $booking = $duty->booking;
    $status = $duty->status;
    $lastKm = \App\Domain\Operations\Models\OdometerReading::latestFor($duty->vehicle_id)?->reading_km;
@endphp

<x-layouts::app :title="$duty->number">
    <div class="page-header">
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <h1>{{ $duty->number }}</h1>
                <x-status :tone="$status->tone()" :icon="$status->icon()">{{ $status->label() }}</x-status>
            </div>
            <p class="text-body-secondary mb-0 mt-1">
                {{ $duty->vehicle->displayRegistration() }} · {{ $duty->driver->name }}
                @if ($booking) · <a href="{{ route('bookings.show', $booking) }}">{{ $booking->number }}</a>@endif
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <x-button variant="secondary" icon="file-text" :href="route('duties.slip', $duty)" target="_blank" rel="noopener">Duty slip</x-button>
            @if ($duty->driver->phone && $status->isActive())
                <x-button variant="secondary" icon="message-circle" target="_blank" rel="noopener"
                    :href="'https://wa.me/'.ltrim($duty->driver->phone, '+').'?text='.rawurlencode('New duty '.$duty->number.', '.$at($duty->planned_start_at).($booking ? ' · '.$booking->route() : '').'. Open: '.route('my.duties.show', $duty))">Send to driver</x-button>
            @endif
            @can('duties.manage')
                @if (in_array($status, [DutyStatus::Assigned, DutyStatus::Accepted], true))
                    <x-button variant="ghost" icon="circle-x" data-bs-toggle="modal" data-bs-target="#cancel-duty">Cancel duty</x-button>
                @endif
            @endcan
        </div>
    </div>

    <x-session-status class="mb-4" />
    <x-error-summary class="mb-4" />
    @if ($status === DutyStatus::Cancelled)<div class="alert alert-warning" role="status">Cancelled: {{ $duty->cancel_reason }}</div>@endif
    @foreach (\App\Domain\Telemetry\Insights::advice($duty) as $advice)<div class="alert alert-warning" role="status"><x-icon name="triangle-alert" /> {{ $advice }}</div>@endforeach

    <div class="row g-4">
        <div class="col-lg-6">
            <x-card title="Trip" class="mb-4">
                <dl class="row mb-0">
                    @if ($booking)
                        <dt class="col-sm-4 fw-medium text-body-secondary">Customer</dt>
                        <dd class="col-sm-8">{{ $booking->customer->name }}@if ($booking->customer->phone)<div class="small mb-1">{{ Phone::display($booking->customer->phone) }}</div><div class="d-flex flex-wrap gap-2"><x-contact-buttons :phone="$booking->customer->phone" /></div>@endif</dd>
                        <dt class="col-sm-4 fw-medium text-body-secondary">Route</dt><dd class="col-sm-8">{{ $booking->route() }}</dd>
                    @endif
                    <dt class="col-sm-4 fw-medium text-body-secondary">Planned</dt><dd class="col-sm-8">{{ $at($duty->planned_start_at) }} – {{ $at($duty->planned_end_at) }}</dd>
                    <dt class="col-sm-4 fw-medium text-body-secondary">Vehicle</dt><dd class="col-sm-8"><a href="{{ route('vehicles.show', $duty->vehicle) }}">{{ $duty->vehicle->displayRegistration() }}</a> · {{ $duty->vehicle->title() }}</dd>
                    <dt class="col-sm-4 fw-medium text-body-secondary">Driver</dt><dd class="col-sm-8"><a href="{{ route('drivers.show', $duty->driver) }}">{{ $duty->driver->name }}</a>@if ($duty->driver->isOutside()) <span class="text-body-secondary">(from {{ $duty->driver->operator_name }})</span>@endif · {{ Phone::display($duty->driver->phone) }}@if ($duty->driver->phone)<div class="d-flex flex-wrap gap-2 mt-1"><x-contact-buttons :phone="$duty->driver->phone" who="driver" /></div>@endif</dd>
                    @if ($status === DutyStatus::InProgress)
                        @php $phoneFix = \App\Domain\Telemetry\PhoneTracking::lastFor($duty); @endphp
                        <dt class="col-sm-4 fw-medium text-body-secondary">Driver's phone</dt>
                        <dd class="col-sm-8">@if ($phoneFix && $phoneFix->fixed_at->gt(now()->subSeconds(\App\Domain\Telemetry\PhoneTracking::FRESH_SECONDS)))<x-status tone="success" icon="radio">Sharing location</x-status> <span class="small text-body-secondary">sent {{ $phoneFix->fixed_at->diffForHumans() }} · ±{{ $phoneFix->accuracy_m }} m</span>@else<x-status icon="radio">Sharing off</x-status>@if ($phoneFix) <span class="small text-body-secondary">last {{ $phoneFix->fixed_at->diffForHumans() }}</span>@endif @endif</dd>
                    @endif
                    <dt class="col-sm-4 fw-medium text-body-secondary">Driver pay</dt>
                    <dd class="col-sm-8 mb-0">
                        {{ $duty->driver_pay_minor !== null ? \App\Support\Money::format($duty->driver_pay_minor) : 'Not set' }}
                        @if ($duty->driver_pay_minor && $status === DutyStatus::Completed)<span class="small text-body-secondary">· owed to the driver</span>@endif
                        @can('money.view')<span class="small">· <a href="{{ route('money.drivers.show', $duty->driver) }}">driver account</a></span>@endcan
                    </dd>
                </dl>
                @can('duties.manage')
                    @if ($status !== DutyStatus::Cancelled)
                        <details class="mt-3" @if ($errors->has('driver_pay')) open @endif>
                            <summary>Change driver pay</summary>
                            <form method="POST" action="{{ route('duties.pay', $duty) }}" class="d-flex flex-wrap align-items-start gap-2 mt-2" novalidate>
                                @csrf
                                <div><x-input name="driver_pay" label="Pay for this trip" prefix="₹" inputmode="decimal" class="num"
                                    :value="$duty->driver_pay_minor !== null ? \App\Support\Money::toInput($duty->driver_pay_minor) : ''"
                                    :help="$status === DutyStatus::Completed ? 'The driver account is corrected: the old amount is reversed.' : null" /></div>
                                <div class="mt-md-4 pt-md-2"><x-button type="submit" variant="secondary">Save</x-button></div>
                            </form>
                        </details>
                    @endif
                @endcan
            </x-card>

            <x-card title="Odometer">
                <dl class="row mb-0">
                    @foreach (['Start' => $duty->startReading, 'End' => $duty->endReading] as $label => $reading)
                        <dt class="col-sm-4 fw-medium text-body-secondary">{{ $label }}</dt>
                        <dd class="col-sm-8">
                            @if ($reading)
                                <span class="num">{{ \Illuminate\Support\Number::format($reading->reading_km, locale: 'en_IN') }} km</span>
                                <span class="small text-body-secondary">· {{ $at($reading->read_at) }}</span>
                                @if ($reading->photo_path) · <a href="{{ route('duties.photo', [$duty, $reading]) }}" target="_blank" rel="noopener">photo</a>@endif
                            @else
                                —
                            @endif
                        </dd>
                    @endforeach
                    @if ($duty->kilometres() !== null)
                        <dt class="col-sm-4 fw-medium text-body-secondary">Distance</dt><dd class="col-sm-8 fw-semibold">{{ \Illuminate\Support\Number::format($duty->kilometres(), locale: 'en_IN') }} km</dd>
                    @endif
                    @php $gpsKm = \App\Domain\Telemetry\Gps::dutyKm($duty); @endphp
                    @if ($gpsKm !== null)
                        <dt class="col-sm-4 fw-medium text-body-secondary">GPS distance</dt>
                        <dd class="col-sm-8"><span class="num">{{ \Illuminate\Support\Number::format($gpsKm, locale: 'en_IN') }} km</span>
                            @if (\App\Domain\Telemetry\Gps::kmMismatch($gpsKm, $duty->kilometres()))
                                <x-status tone="warning" icon="triangle-alert" class="ms-1">Differs from the odometer by more than {{ config('gps.km_mismatch_percent') }}%</x-status>
                            @endif
                            <div class="small text-body-secondary">Counted by the GPS tracker; the odometer stays the figure for billing.</div>
                        </dd>
                    @endif
                    @if ($duty->customer_ack_name)
                        <dt class="col-sm-4 fw-medium text-body-secondary">Signed by</dt><dd class="col-sm-8">{{ $duty->customer_ack_name }}</dd>
                    @endif
                </dl>
            </x-card>
        </div>

        <div class="col-lg-6">
            @can('gps.share')
                @include('gps._share', ['storeRoute' => 'duties.share', 'offRoute' => 'duties.unshare'])
            @endcan
            @can('duties.manage')
                @if (in_array($status, [DutyStatus::Assigned, DutyStatus::Accepted, DutyStatus::InProgress], true))
                    @php $starting = $status !== DutyStatus::InProgress; @endphp
                    <x-card :title="$starting ? 'Start the duty' : 'End the duty'" class="mb-4">
                        <p class="small text-body-secondary">Recorded for the driver from the office. With the driver app, the driver does this from their phone.</p>
                        <form method="POST" action="{{ route($starting ? 'duties.start' : 'duties.end', $duty) }}" enctype="multipart/form-data" novalidate>
                            @csrf
                            <x-input name="reading_km" label="Odometer reading (km)" inputmode="numeric" class="num" required
                                :help="$starting ? ($lastKm ? 'Last recorded: '.number_format($lastKm).' km.' : 'First reading for this vehicle.') : 'Started at '.number_format($duty->startReading->reading_km).' km.'" />
                            <x-input name="read_at" label="Time" type="datetime-local" :value="$nowLocal" />
                            <x-input name="photo" label="Photo of the odometer" type="file" accept="image/*" capture="environment" help="Optional here; settles any dispute about km." />
                            @unless ($starting)
                                <x-input name="customer_ack_name" label="Customer's name (signed the slip)" />
                            @endunless
                            <x-button type="submit" :icon="$starting ? 'navigation' : 'circle-check'">{{ $starting ? 'Start duty' : 'End duty' }}</x-button>
                        </form>
                    </x-card>
                @endif
            @endcan
            @can('duties.manage')
                @if (in_array($status, [DutyStatus::InProgress, DutyStatus::Completed], true))
                    @php
                        $local = fn ($value) => $value?->copy()->timezone($timezone)->format('Y-m-d\TH:i');
                        $finished = $status === DutyStatus::Completed;
                    @endphp
                    <details class="card mb-4" id="correct" @if ($errors->hasAny(['start_at', 'start_km', 'end_at', 'end_km', 'reason', 'correct'])) open @endif>
                        <summary class="card-body fw-medium">Correct the trip</summary>
                        <div class="card-body pt-0">
                            <p class="small text-body-secondary">When the driver started late, ended early or typed a wrong reading. GPS figures and the km follow the new values. The change and the reason go into the history.</p>
                            @error('correct')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
                            <form method="POST" action="{{ route('duties.correct', $duty) }}" novalidate>
                                @csrf
                                <div class="row g-2">
                                    <div class="col-sm-7"><x-input name="start_at" label="Started" type="datetime-local" :value="$local($duty->actual_start_at)" required /></div>
                                    <div class="col-sm-5"><x-input name="start_km" label="Odometer at start (km)" inputmode="numeric" class="num" :value="$duty->startReading?->reading_km" required /></div>
                                    @if ($finished)
                                        <div class="col-sm-7"><x-input name="end_at" label="Ended" type="datetime-local" :value="$local($duty->actual_end_at)" required /></div>
                                        <div class="col-sm-5"><x-input name="end_km" label="Odometer at end (km)" inputmode="numeric" class="num" :value="$duty->endReading?->reading_km" required /></div>
                                    @endif
                                </div>
                                <x-input name="reason" label="Why?" required help="For example: driver started the app a day late." />
                                <x-button type="submit" variant="secondary" icon="pencil">Save the correction</x-button>
                            </form>
                        </div>
                    </details>
                @endif
            @endcan
            @can('duties.delete')
                <details class="card mb-4 border-danger-subtle" @if ($errors->has('delete_reason')) open @endif>
                    <summary class="card-body fw-medium text-danger-emphasis">Delete this trip</summary>
                    <div class="card-body pt-0">
                        <p class="small text-body-secondary">For a trip entered by mistake. It disappears from the calendar, GPS and reports. @if ($status === DutyStatus::Completed && $duty->driver_pay_minor)The driver's pay of {{ \App\Support\Money::format($duty->driver_pay_minor) }} is reversed in the books. @endif Its expenses stay on the vehicle; its odometer readings are removed.</p>
                        <form method="POST" action="{{ route('duties.destroy', $duty) }}" novalidate onsubmit="return confirm('Delete {{ $duty->number }}? This cannot be undone from the app.')">
                            @csrf
                            @method('DELETE')
                            <x-input name="delete_reason" label="Why?" required />
                            <x-button type="submit" variant="danger" icon="trash-2">Delete trip</x-button>
                        </form>
                    </div>
                </details>
            @endcan
            @foreach ($duty->inspections as $inspection)
                <x-card :title="'Vehicle check ('.$inspection->stage.')'" class="mb-4">
                    @if ($inspection->problems)
                        <div class="alert alert-danger mb-2" role="status">
                            <strong>{{ $inspection->problems }} {{ \Illuminate\Support\Str::plural('problem', $inspection->problems) }}:</strong> {{ implode(', ', $inspection->problemLabels()) }}
                        </div>
                    @else
                        <p class="mb-2"><x-status tone="success" icon="circle-check">All {{ count($inspection->items) }} items OK</x-status></p>
                    @endif
                    @if ($inspection->notes)<p class="mb-1" style="white-space: pre-line">{{ $inspection->notes }}</p>@endif
                    <p class="small text-body-secondary mb-0">{{ $at($inspection->created_at) }}</p>
                </x-card>
            @endforeach
            @can('money.view')
                @php $breakdown = \App\Domain\Reports\Finance::dutyBreakdown($duty); @endphp
                @if ($breakdown->isNotEmpty())
                    @php
                        $profit = $breakdown->sum(fn ($r) => $r['account']->type === 'income' ? $r['amount'] : -$r['amount']);
                    @endphp
                    <x-card title="Profit on this duty" class="mb-4">
                        <dl class="row mb-0">
                            @foreach ($breakdown as $row)
                                <dt class="col-8 fw-normal">{{ $row['account']->name }}</dt>
                                <dd class="col-4 text-end num mb-1">{{ $row['account']->type === 'income' ? '' : '−' }}{{ \App\Support\Money::format($row['amount']) }}</dd>
                            @endforeach
                            <dt class="col-8 fw-semibold border-top pt-2">Profit</dt>
                            <dd @class(['col-4 text-end num fw-semibold border-top pt-2 mb-0', 'text-danger-emphasis' => $profit < 0])>{{ \App\Support\Money::format($profit) }}</dd>
                        </dl>
                        @if ($duty->kilometres())<p class="small text-body-secondary mt-2 mb-0">{{ \App\Support\Money::format(intdiv($profit, $duty->kilometres())) }} per km over {{ number_format($duty->kilometres()) }} km.</p>@endif
                    </x-card>
                @endif
            @endcan
            @canany(['expenses.view', 'expenses.manage'])
                <x-card title="Expenses" class="mb-4" flush>
                    @if ($duty->expenses->isEmpty())
                        <p class="text-body-secondary px-3 py-3 mb-0">No expenses recorded for this duty.</p>
                    @else
                        <ul class="list-group list-group-flush">
                            @foreach ($duty->expenses as $expense)
                                <li class="list-group-item d-flex justify-content-between align-items-center gap-2">
                                    <span>
                                        @can('expenses.view')<a href="{{ route('expenses.show', $expense) }}">{{ $expense->category->label() }}</a>@else{{ $expense->category->label() }}@endcan
                                        <span class="small text-body-secondary">· {{ $expense->paid_by === 'driver' ? 'driver paid' : 'office paid' }}@if ($expense->billable) · charge customer @endif</span>
                                    </span>
                                    <span class="d-flex align-items-center gap-2">
                                        <span class="num">{{ \App\Support\Money::format($expense->amount_minor) }}</span>
                                        <x-status :tone="$expense->status->tone()" :icon="$expense->status->icon()">{{ $expense->status->label() }}</x-status>
                                    </span>
                                </li>
                            @endforeach
                            <li class="list-group-item d-flex justify-content-between fw-semibold">
                                <span>Total (not rejected)</span>
                                <span class="num">{{ \App\Support\Money::format($duty->expenses->where('status', '!=', \App\Domain\Expenses\Enums\ExpenseStatus::Rejected)->sum('amount_minor')) }}</span>
                            </li>
                        </ul>
                    @endif
                    @can('expenses.manage')
                        <div class="px-3 py-3 border-top"><x-button variant="secondary" size="sm" icon="plus" :href="route('expenses.create', ['duty' => $duty->id])">Add expense</x-button></div>
                    @endcan
                </x-card>
            @endcanany
            @if ($duty->notes)
                <x-card title="Notes" class="mb-4"><p class="mb-0" style="white-space: pre-line">{{ $duty->notes }}</p></x-card>
            @endif
            @can('activity.view')
                <x-card title="History"><x-audit-trail :subject="$duty" /></x-card>
            @endcan
        </div>
    </div>

    @can('duties.manage')
        <x-modal id="cancel-duty" title="Cancel this duty?">
            <form method="POST" action="{{ route('duties.cancel', $duty) }}" id="cancel-duty-form" novalidate>
                @csrf
                <x-input name="cancel_reason" label="Reason" required help="e.g. Vehicle changed, customer cancelled." />
            </form>
            <x-slot:footer>
                <x-button variant="secondary" data-bs-dismiss="modal">Keep duty</x-button>
                <x-button type="submit" form="cancel-duty-form" variant="danger">Cancel duty</x-button>
            </x-slot:footer>
        </x-modal>
    @endcan
</x-layouts::app>
