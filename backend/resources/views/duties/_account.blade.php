{{-- The trip's account: customer side and driver side, worked out from the books; settle with the driver from here. Needs $duty. --}}
@php
    use App\Support\Money;
    $account = \App\Domain\Reports\TripAccount::for($duty);
    $customer = $account['customer'];
    $driver = $account['driver'];
    $sign = fn (int $minor) => ($minor < 0 ? '−' : '+').Money::format(abs($minor));
@endphp
<x-card title="Trip account" class="mb-4" id="account">
    @if ($customer)
        <h3 class="h6 fw-bold mb-1">Customer · {{ $duty->booking->customer->name }}</h3>
        <dl class="m-kv mb-2">
            <div><dt>Agreed (quote)</dt><dd>{{ $customer['agreed'] !== null ? Money::format($customer['agreed']) : '—' }}</dd></div>
            <div><dt>Invoiced</dt><dd>{{ Money::format($customer['invoiced']) }}</dd></div>
            <div><dt>Received</dt><dd>{{ Money::format($customer['received']) }}</dd></div>
            @if ($customer['to_bill'])<div><dt>Extras not yet billed <span class="small">(toll, parking…)</span></dt><dd class="text-warning-emphasis">{{ Money::format($customer['to_bill']) }}</dd></div>@endif
            @php $owes = $customer['due'] + $customer['to_bill']; @endphp
            @if (! $customer['invoiced'] && ! $customer['agreed'])
                <div class="is-total"><dt>No quote or invoice yet</dt><dd>{{ Money::format($customer['received']) }} paid</dd></div>
            @else
                <div class="is-total"><dt>{{ $owes >= 0 ? 'Customer still owes' : 'Customer paid in excess' }}</dt><dd @class(['text-danger-emphasis' => $owes > 0])>{{ Money::format(abs($owes)) }}</dd></div>
            @endif
        </dl>
        @can('billing.manage')
            <div class="d-flex flex-wrap gap-2 mb-4">
                @if (in_array($duty->booking->status->value, ['confirmed', 'completed'], true))
                    <x-button size="sm" variant="secondary" icon="file-check" :href="route('invoices.create', $duty->booking)">{{ $customer['invoiced'] ? 'Invoice the extras' : 'Create invoice' }}</x-button>
                @endif
                <x-button size="sm" variant="secondary" icon="banknote" :href="route('bookings.show', $duty->booking).'#money'">Record payment</x-button>
            </div>
        @endcan
    @endif

    @if ($driver)
        <h3 class="h6 fw-bold mb-1">Driver · {{ $duty->driver->name }}</h3>
        <dl class="m-kv">
            <div><dt>Trip pay @can('duties.manage')<a href="#pay" class="small">change</a>@endcan</dt><dd>{{ $sign($driver['pay']) }}</dd></div>
            <div><dt>Bills the driver paid (approved)</dt><dd>{{ $sign($driver['bills']) }}</dd></div>
            @if ($driver['collected'])<div><dt>Customer money the driver collected</dt><dd>{{ $sign(-$driver['collected']) }}</dd></div>@endif
            @if ($driver['paid'])<div><dt>{{ $driver['paid'] > 0 ? 'Paid to the driver (advance, settlement)' : 'Handed over by the driver' }}</dt><dd>{{ $sign(-$driver['paid']) }}</dd></div>@endif
            @if ($driver['other'])<div><dt>Other entries</dt><dd>{{ $sign(-$driver['other']) }}</dd></div>@endif
            <div class="is-total">
                <dt>{{ $driver['balance'] < 0 ? 'To give the driver' : ($driver['balance'] > 0 ? 'Driver to hand over' : 'Settled') }}</dt>
                <dd @class(['text-primary-emphasis' => $driver['balance'] < 0, 'text-warning-emphasis' => $driver['balance'] > 0])>{{ Money::format(abs($driver['balance'])) }}</dd>
            </div>
        </dl>
        @if ($driver['waiting_count'])
            <p class="small text-warning-emphasis mt-2 mb-0"><x-icon name="clock" size="14" /> {{ Money::format($driver['waiting']) }} in {{ $driver['waiting_count'] }} {{ Str::plural('bill', $driver['waiting_count']) }} paid by the driver {{ $driver['waiting_count'] === 1 ? 'waits' : 'wait' }} for approval; added here once approved.</p>
        @endif
        @can('money.manage')
            @php
                $direction = old('direction', $driver['balance'] > 0 ? 'receive' : 'pay');
                $moneyAccounts = \App\Domain\Ledger\Models\Account::money()->get();
            @endphp
            <details class="m-fold mt-3 mb-0" @if ($errors->hasAny(['amount', 'account_id', 'moved_on', 'direction'])) open @endif>
                <summary>{{ $driver['balance'] ? 'Settle this trip with '.Str::before($duty->driver->name, ' ') : 'Give an advance or settle' }}</summary>
                <div class="m-fold-body">
                    <form method="POST" action="{{ route('money.drivers.move', $duty->driver) }}" novalidate>
                        @csrf
                        <input type="hidden" name="token" value="{{ Str::uuid() }}">
                        <input type="hidden" name="duty_id" value="{{ $duty->id }}">
                        <fieldset class="mb-3">
                            <legend class="form-label fs-6">Money</legend>
                            @foreach (['pay' => 'Office pays the driver', 'receive' => 'Driver hands over to the office'] as $value => $label)
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="direction" id="direction-{{ $value }}" value="{{ $value }}" @checked($direction === $value)>
                                    <label class="form-check-label" for="direction-{{ $value }}">{{ $label }}</label>
                                </div>
                            @endforeach
                        </fieldset>
                        <div class="row g-2">
                            <div class="col-sm-6"><x-input name="amount" label="Amount" prefix="₹" inputmode="decimal" class="num" required :value="$driver['balance'] ? Money::toInput(abs($driver['balance'])) : ''" /></div>
                            <div class="col-sm-6">
                                <x-input name="account_id" label="Cash or bank" type="select" required>
                                    <option value="">Choose…</option>
                                    @foreach ($moneyAccounts as $option)<option value="{{ $option->id }}" @selected((string) old('account_id', $moneyAccounts->count() === 1 ? $option->id : null) === (string) $option->id)>{{ $option->name }}</option>@endforeach
                                </x-input>
                            </div>
                            <div class="col-sm-6"><x-input name="moved_on" label="Date" type="date" required :value="app(\App\Domain\Tenancy\CurrentOrganization::class)->today()->toDateString()" /></div>
                            <div class="col-sm-6"><x-input name="note" label="Note" help="e.g. UPI, advance for fuel." /></div>
                        </div>
                        <x-button type="submit" icon="hand-coins">Save</x-button>
                    </form>
                </div>
            </details>
        @endcan
    @else
        <p class="small text-body-secondary mb-0">Another operator's driver: there is no driver pay or settlement with them here.</p>
    @endif
</x-card>
