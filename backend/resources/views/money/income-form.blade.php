@php $timezone = app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone; @endphp
<x-layouts::app title="Record income">
    <x-page-header title="Record income" />
    <x-error-summary class="mb-4" />

    <x-card style="max-width: 720px">
        <form method="POST" action="{{ route('money.incomes.store') }}" enctype="multipart/form-data" novalidate>
            @csrf
            <div class="row g-3">
                <div class="col-sm-6">
                    <x-input name="category" label="What for?" type="select" required>
                        <option value="">Choose…</option>
                        @foreach (\App\Domain\Ledger\Models\MoneyCategory::options('income') as $value => $label)
                            <option value="{{ $value }}" @selected(old('category') === $value)>{{ $label }}</option>
                        @endforeach
                    </x-input>
                </div>
                <div class="col-sm-6"><x-input name="amount" label="Amount" prefix="₹" inputmode="decimal" class="num" required /></div>
                <div class="col-sm-6"><x-input name="received_on" label="Date received" type="date" required :value="now($timezone)->toDateString()" :max="now($timezone)->toDateString()" /></div>
                <div class="col-sm-6">
                    <x-input name="account_id" label="Came into" type="select" required help="The cash, bank or UPI account.">
                        <option value="">Choose…</option>
                        @foreach ($moneyAccounts as $account)<option value="{{ $account->id }}" @selected((string) old('account_id') === (string) $account->id)>{{ $account->name }}</option>@endforeach
                    </x-input>
                </div>
            </div>
            @if ($moneyAccounts->isEmpty() && auth()->user()->can('money.manage'))
                <p class="small text-body-secondary">No money accounts yet. <a href="{{ route('money.accounts') }}">Add cash, bank and UPI</a> first.</p>
            @endif
            <x-input name="party_id" label="From whom" type="select" help="A customer or a partner on your contacts, if any.">
                <option value="">Nobody in particular</option>
                @foreach ($parties as $party)<option value="{{ $party->id }}" @selected((string) old('party_id') === (string) $party->id)>{{ $party->name }}</option>@endforeach
            </x-input>
            <div class="row g-3">
                <div class="col-sm-6">
                    <x-input name="duty_id" label="Trip" type="select" help="Picking a trip also sets its vehicle.">
                        <option value="">No trip</option>
                        @foreach ($duties as $d)
                            <option value="{{ $d->id }}" @selected((string) old('duty_id', $duty) === (string) $d->id)>{{ $d->number }} · {{ $d->planned_start_at->copy()->timezone($timezone)->format('d M') }} · {{ $d->vehicle->displayRegistration() }}</option>
                        @endforeach
                    </x-input>
                </div>
                <div class="col-sm-6">
                    <x-input name="vehicle_id" label="Vehicle" type="select">
                        <option value="">None</option>
                        @foreach ($vehicles as $vehicle)<option value="{{ $vehicle->id }}" @selected((string) old('vehicle_id') === (string) $vehicle->id)>{{ $vehicle->displayRegistration() }}</option>@endforeach
                    </x-input>
                </div>
            </div>
            <x-input name="description" label="Note" help="e.g. Tea County commission for November." />
            <x-input name="receipt" label="Receipt photo" type="file" accept="image/*" help="Optional: a photo of the slip or the UPI screen." />
            <x-button type="submit" icon="check">Save income</x-button>
        </form>
    </x-card>
</x-layouts::app>
