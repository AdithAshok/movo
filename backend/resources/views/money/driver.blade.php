@php
    use App\Support\Money;
    $today = app(\App\Domain\Tenancy\CurrentOrganization::class)->today()->toDateString();
    $direction = old('direction', $balance > 0 ? 'receive' : 'pay');
@endphp

<x-layouts::app :title="$driver->name.': account'">
    <x-report-header :title="'Driver statement: '.$driver->name" :period="'As of '.app(\App\Domain\Tenancy\CurrentOrganization::class)->today()->format('d M Y')">
        <x-slot:actions><x-button variant="secondary" icon="id-card" :href="route('drivers.show', $driver)">Profile</x-button></x-slot:actions>
    </x-report-header>
    <p class="mb-4">{{ $balance < 0 ? 'Office owes the driver' : ($balance > 0 ? 'Driver holds office money' : 'Settled') }} <span class="h3 num ms-2">{{ Money::format(abs($balance)) }}</span></p>

    <x-session-status class="mb-4" />
    <x-error-summary class="mb-4" />

    <div class="row g-4">
        <div class="col-lg-8">
            <x-card flush>
                @if ($lines->isEmpty())
                    <x-empty-state title="Nothing yet" icon="receipt">Trip pay appears when a duty with pay is completed; costs when the driver's expenses are approved.</x-empty-state>
                @else
                    <div class="table-responsive">
                        <table class="table mb-0 align-middle">
                            <thead>
                                <tr><th scope="col">Date</th><th scope="col">Details</th>
                                    <th scope="col" class="text-end">Owed to driver</th><th scope="col" class="text-end">Owed by driver</th>
                                    <th scope="col" class="text-end">Position</th>@can('money.manage')<th scope="col"><span class="visually-hidden">Actions</span></th>@endcan</tr>
                            </thead>
                            <tbody>
                                @foreach ($lines as $line)
                                    <tr @class(['text-body-secondary' => $line->is_reversed || $line->reversal_of_id])>
                                        <td class="text-nowrap">{{ \Illuminate\Support\Carbon::parse($line->entry_date)->format('d M Y') }}</td>
                                        <td>
                                            @can('money.view')<a href="{{ route('money.entries.show', $line->journal_entry_id) }}">{{ $line->narration }}</a>@else{{ $line->narration }}@endcan
                                            @if ($line->is_reversed)<span class="small"> (undone)</span>@endif
                                        </td>
                                        <td class="text-end num">{{ $line->credit_minor ? Money::format($line->credit_minor) : '' }}</td>
                                        <td class="text-end num">{{ $line->debit_minor ? Money::format($line->debit_minor) : '' }}</td>
                                        <td class="text-end num text-nowrap">{{ Money::format(abs((int) $line->running)) }} {{ (int) $line->running < 0 ? 'to driver' : ((int) $line->running > 0 ? 'by driver' : '') }}</td>
                                        @can('money.manage')
                                            <td class="text-end">
                                                @if (str_starts_with($line->idempotency_key, 'driver:') && ! $line->is_reversed && ! $line->reversal_of_id)
                                                    <form method="POST" action="{{ route('money.drivers.undo', [$driver, $line->journal_entry_id]) }}">
                                                        @csrf
                                                        <x-button type="submit" variant="ghost" size="sm" aria-label="Undo {{ $line->narration }}">Undo</x-button>
                                                    </form>
                                                @endif
                                            </td>
                                        @endcan
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>
            <div class="mt-3">{{ $lines->links() }}</div>
        </div>

        @can('money.manage')
            <div class="col-lg-4 no-print">
                <x-card title="Settle up">
                    @if ($moneyAccounts->isEmpty())
                        <p class="mb-0">Add a <a href="{{ route('money.accounts') }}">money account</a> first.</p>
                    @else
                        <form method="POST" action="{{ route('money.drivers.move', $driver) }}" novalidate>
                            @csrf
                            <input type="hidden" name="token" value="{{ \Illuminate\Support\Str::uuid() }}">
                            <fieldset class="mb-3">
                                <legend class="form-label fs-6">What happened?</legend>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="direction" id="direction-pay" value="pay" @checked($direction === 'pay')>
                                    <label class="form-check-label" for="direction-pay">We paid the driver (trip pay or advance)</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="direction" id="direction-receive" value="receive" @checked($direction === 'receive')>
                                    <label class="form-check-label" for="direction-receive">The driver handed money over</label>
                                </div>
                            </fieldset>
                            <x-input name="amount" label="Amount" prefix="₹" inputmode="decimal" class="num" required
                                :value="old('amount', $balance !== 0 ? Money::toInput(abs($balance)) : '')" help="Filled with the amount that settles the account." />
                            <x-input name="account_id" label="Money account" type="select" required>
                                @foreach ($moneyAccounts as $account)
                                    <option value="{{ $account->id }}" @selected((string) old('account_id', $moneyAccounts->firstWhere('money_kind', 'cash')?->id) === (string) $account->id)>{{ $account->name }}</option>
                                @endforeach
                            </x-input>
                            <x-input name="moved_on" label="Date" type="date" :value="$today" required />
                            <x-input name="note" label="Note" help="e.g. November trips, UPI 5521." />
                            <x-button type="submit" icon="hand-coins">Record</x-button>
                        </form>
                    @endif
                </x-card>
            </div>
        @endcan
    </div>
</x-layouts::app>
