@php use App\Domain\Expenses\Models\Expense; $today = app(\App\Domain\Tenancy\CurrentOrganization::class)->today()->toDateString(); @endphp

<x-layouts::app :title="'Record service: '.$vehicle->displayRegistration()">
    <x-page-header :title="'Record service: '.$vehicle->displayRegistration()" />
    <x-error-summary class="mb-4" />

    <form method="POST" action="{{ route('maintenance.store', $vehicle) }}" novalidate style="max-width: 720px">
        @csrf
        <x-card title="Visit" class="mb-4">
            <div class="row">
                <div class="col-sm-6"><x-input name="started_on" label="Date" type="date" :value="$today" required /></div>
                <div class="col-sm-6"><x-input name="odometer_km" label="Odometer (km)" inputmode="numeric" class="num"
                    :help="$lastKm ? 'Last recorded: '.number_format($lastKm).' km.' : 'Restarts km-based items from this reading.'" /></div>
            </div>
            <x-input name="garage" label="Garage" help="e.g. Tata dealer (Concorde Motors), or the local garage." />
            <input type="hidden" name="in_garage" value="0">
            <x-checkbox name="in_garage" label="The vehicle is still in the garage" :checked="(bool) old('in_garage')"
                help="It shows as In maintenance (and trips warn) until you mark it back on the road." />
        </x-card>

        <x-card title="Work done" class="mb-4">
            @error('done')<div class="alert alert-danger py-2" role="alert">{{ $message }}</div>@enderror
            @if ($schedules->isNotEmpty())
                <fieldset class="mb-3">
                    <legend class="form-label fs-6">Schedule items done (they restart from this date and odometer)</legend>
                    @foreach ($schedules as $schedule)
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="done[]" value="{{ $schedule->id }}" id="done-{{ $schedule->id }}" @checked(in_array((string) $schedule->id, old('done', []), true))>
                            <label class="form-check-label" for="done-{{ $schedule->id }}">{{ $schedule->label }} <span class="text-body-secondary small">({{ $schedule->interval() }})</span></label>
                        </div>
                    @endforeach
                </fieldset>
            @endif
            <x-input name="description" label="Details" type="textarea" help="Parts replaced, complaints fixed, the next thing to watch." />
        </x-card>

        <x-card title="Bill" class="mb-4">
            <div class="row">
                <div class="col-sm-6"><x-input name="amount" label="Amount" prefix="₹" inputmode="decimal" class="num" help="Leave empty if there is no bill yet." /></div>
                <div class="col-sm-6">
                    <x-input name="paid_from_account_id" label="Paid from" type="select">
                        <option value="">Choose…</option>
                        @foreach ($moneyAccounts as $account)<option value="{{ $account->id }}" @selected((string) old('paid_from_account_id') === (string) $account->id)>{{ $account->name }}</option>@endforeach
                    </x-input>
                </div>
            </div>
            <input type="hidden" name="paid_by" value="office">
            <p class="small text-body-secondary mb-0">Saved as a repair expense for this vehicle, so it appears in the books and the profit report.</p>
        </x-card>

        <div class="d-flex gap-2">
            <x-button type="submit" icon="wrench">Save</x-button>
            <x-button variant="secondary" :href="route('vehicles.show', $vehicle)">Cancel</x-button>
        </div>
    </form>
</x-layouts::app>
