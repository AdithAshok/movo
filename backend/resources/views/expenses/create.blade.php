@php
    use App\Domain\Expenses\Enums\ExpenseCategory;
    use App\Domain\Expenses\Models\Expense;
    $current = app(\App\Domain\Tenancy\CurrentOrganization::class);
    $timezone = $current->get()->timezone;
    $today = $current->today()->toDateString();
    // Ticks "charge the customer" when a toll / parking / permit / border tax category is picked.
    $billableValues = collect(ExpenseCategory::cases())->filter->billableByDefault()->map(fn ($c) => "'{$c->value}'")->implode(',');
    $billableJs = "document.getElementById('billable').checked = [{$billableValues}].includes(this.value)";
@endphp

<x-layouts::app title="Record expense">
    <x-page-header title="Record expense" />
    <x-error-summary class="mb-4" />

    <x-card style="max-width: 720px">
        <form method="POST" action="{{ route('expenses.store') }}" enctype="multipart/form-data" novalidate>
            @csrf
            <div class="row g-3">
                <div class="col-sm-6">
                    <x-input name="spent_on" label="Date" type="date" required :value="$today" />
                </div>
                <div class="col-sm-6">
                    <x-input name="category" label="Category" type="select" required :onchange="$billableJs">
                        <option value="">Choose…</option>
                        @foreach (\App\Domain\Ledger\Models\MoneyCategory::options('expense') as $value => $label)
                            <option value="{{ $value }}" @selected(old('category') === $value)>{{ $label }}</option>
                        @endforeach
                    </x-input>
                    @can('money.manage')<p class="small text-body-secondary mt-n2 mb-0">Not in the list? <a href="{{ route('money.categories') }}">Add a category</a>.</p>@endcan
                </div>
                <div class="col-sm-6">
                    <x-input name="amount" label="Amount" prefix="₹" inputmode="decimal" class="num" required />
                </div>
                <div class="col-sm-6">
                    <x-input name="litres" label="Litres" inputmode="decimal" class="num" help="Fuel only. Used for km per litre." />
                    <x-checkbox name="full_tank" label="Filled the tank to full" :checked="(bool) old('full_tank')" help="Tick when the tank was filled to the top, so MOVO can measure km per litre between full fills." />
                </div>
            </div>

            <x-input name="paid_by" label="Who paid?" type="select" required>
                @foreach (Expense::PAID_BY as $value => $label)
                    <option value="{{ $value }}" @selected(old('paid_by', 'office') === $value)>{{ $label }}</option>
                @endforeach
            </x-input>
            <x-input name="paid_from_account_id" label="Paid from" type="select" help="When the office paid: the cash, bank or FASTag account it came out of.">
                <option value="">Choose…</option>
                @foreach ($moneyAccounts as $account)
                    <option value="{{ $account->id }}" @selected((string) old('paid_from_account_id') === (string) $account->id)>{{ $account->name }}</option>
                @endforeach
            </x-input>
            @if ($moneyAccounts->isEmpty() && auth()->user()->can('money.manage'))
                <p class="small text-body-secondary mt-n2">No money accounts yet. <a href="{{ route('money.accounts') }}">Add cash, bank and FASTag</a> first.</p>
            @endif
            <x-checkbox name="billable" label="Charge the customer at actuals" :checked="(bool) old('billable')"
                help="Ticked by default for toll, parking, permit and border tax." />

            <x-input name="duty_id" label="Trip" type="select" help="Leave as no trip for a cost outside trips. Picking a trip also sets its vehicle and driver.">
                <option value="">No trip (vehicle or office cost)</option>
                @foreach ($duties as $d)
                    <option value="{{ $d->id }}" @selected((string) old('duty_id', $duty?->id) === (string) $d->id)>
                        {{ $d->number }} · {{ $d->planned_start_at->copy()->timezone($timezone)->format('d M') }} · {{ $d->vehicle->displayRegistration() }}
                    </option>
                @endforeach
            </x-input>
            <div class="row g-3">
                <div class="col-sm-6">
                    <x-input name="vehicle_id" label="Vehicle" type="select">
                        <option value="">None</option>
                        @foreach ($vehicles as $vehicle)
                            <option value="{{ $vehicle->id }}" @selected((string) old('vehicle_id') === (string) $vehicle->id)>{{ $vehicle->displayRegistration() }}</option>
                        @endforeach
                    </x-input>
                </div>
                <div class="col-sm-6">
                    <x-input name="driver_id" label="Driver" type="select">
                        <option value="">None</option>
                        @foreach ($drivers as $driver)
                            <option value="{{ $driver->id }}" @selected((string) old('driver_id') === (string) $driver->id)>{{ $driver->name }}</option>
                        @endforeach
                    </x-input>
                </div>
            </div>

            <x-input name="description" label="Description" help="e.g. Walayar toll, front tyre puncture." />
            <x-input name="receipt[]" id="receipt" label="Bill or receipt" type="file" accept="image/*,application/pdf" multiple
                :error="$errors->first('receipt') ?: $errors->first('receipt.*')" help="Photos or PDFs, from the camera or the gallery. Up to 5, each under 10 MB." />

            @can('expenses.approve')<p class="small text-body-secondary">You can approve expenses, so this one is approved as you save it.</p>@endcan
            <x-button type="submit" icon="check">Save expense</x-button>
        </form>
    </x-card>
</x-layouts::app>
