{{-- "Record payment" modal. Needs $customer; $booking and $suggested (amount in paise) are optional. --}}
@php
    use App\Domain\Billing\Models\Receipt;
    $booking ??= null;
    $suggested ??= null;
    $moneyAccounts = \App\Domain\Ledger\Models\Account::money()->get();
    $drivers = \App\Domain\People\Models\Driver::whereNull('archived_at')->orderBy('name')->get(['id', 'name']);
    $bookings = $booking ? collect() : \App\Domain\Bookings\Models\Booking::where('party_id', $customer->id)->whereIn('status', ['confirmed', 'completed', 'quoted'])->orderByDesc('pickup_at')->limit(30)->get(['id', 'number']);
@endphp
<x-modal id="record-receipt" title="Record payment from {{ $customer->name }}">
    <form method="POST" action="{{ route('receipts.store') }}" id="record-receipt-form" novalidate>
        @csrf
        <input type="hidden" name="party_id" value="{{ $customer->id }}">
        @if ($booking)
            <input type="hidden" name="booking_id" value="{{ $booking->id }}">
            <p class="small text-body-secondary">For {{ $booking->number }}. Before the invoice, it counts as an advance.</p>
        @else
            <x-input name="booking_id" label="For booking" type="select">
                <option value="">No particular booking</option>
                @foreach ($bookings as $b)<option value="{{ $b->id }}" @selected((string) old('booking_id') === (string) $b->id)>{{ $b->number }}</option>@endforeach
            </x-input>
        @endif
        <x-input name="amount" label="Amount" prefix="₹" inputmode="decimal" class="num" required
            :value="old('amount', $suggested > 0 ? \App\Support\Money::toInput($suggested) : '')" />
        <div class="row">
            <div class="col-sm-6"><x-input name="received_on" label="Date" type="date" :value="app(\App\Domain\Tenancy\CurrentOrganization::class)->today()->toDateString()" required /></div>
            <div class="col-sm-6">
                <x-input name="method" label="How" type="select" required>
                    @foreach (Receipt::METHODS as $value => $label)<option value="{{ $value }}" @selected(old('method', 'upi') === $value)>{{ $label }}</option>@endforeach
                </x-input>
            </div>
        </div>
        <x-input name="into" label="Received into" type="select" required>
            <option value="">Choose…</option>
            <optgroup label="Money accounts">
                @foreach ($moneyAccounts as $account)<option value="account:{{ $account->id }}" @selected(old('into') === "account:{$account->id}")>{{ $account->name }}</option>@endforeach
            </optgroup>
            <optgroup label="Collected by a driver">
                @foreach ($drivers as $driver)<option value="driver:{{ $driver->id }}" @selected(old('into') === "driver:{$driver->id}")>{{ $driver->name }} (driver keeps it until handover)</option>@endforeach
            </optgroup>
        </x-input>
        <x-input name="reference" label="Reference" help="UPI or cheque number, optional." />
    </form>
    <x-slot:footer>
        <x-button variant="secondary" data-bs-dismiss="modal">Cancel</x-button>
        <x-button type="submit" form="record-receipt-form" icon="banknote">Record payment</x-button>
    </x-slot:footer>
</x-modal>
