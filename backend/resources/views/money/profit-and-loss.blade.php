@php
    use App\Support\Money;
    use Illuminate\Support\Carbon;
@endphp

<x-layouts::app title="Profit and loss">
    <x-report-header :title="'Profit and loss'.($vehicle ? ' · '.$vehicle->displayRegistration() : '')"
        :period="Carbon::parse($from)->format('d M Y').' to '.Carbon::parse($to)->format('d M Y')" />

    <form method="GET" class="d-flex flex-wrap align-items-end gap-2 mb-3 no-print">
        <div><x-input name="from" label="From" type="date" :value="$from" /></div>
        <div><x-input name="to" label="To" type="date" :value="$to" /></div>
        <div>
            <x-input name="vehicle" label="Vehicle" type="select">
                <option value="">Whole business</option>
                @foreach ($vehicles as $option)<option value="{{ $option->id }}" @selected($vehicle?->id === $option->id)>{{ $option->displayRegistration() }}</option>@endforeach
            </x-input>
        </div>
        <div class="mb-3"><x-button type="submit" variant="secondary">Show</x-button></div>
    </form>

    <x-card flush>
        <div class="table-responsive">
            <table class="table mb-0 align-middle">
                <thead><tr><th scope="col">Account</th><th scope="col" class="text-end">Amount</th></tr></thead>
                @foreach (['income' => 'Income', 'expense' => 'Expenses'] as $type => $heading)
                    <tbody>
                        <tr class="table-light"><th scope="rowgroup" colspan="2">{{ $heading }}</th></tr>
                        @forelse ($pnl[$type] as $row)
                            <tr>
                                <td class="ps-4"><a href="{{ route('money.accounts.show', $row['account']) }}">{{ $row['account']->name }}</a></td>
                                <td class="text-end num">{{ Money::format($row['amount']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="ps-4 text-body-secondary">None in this period.</td></tr>
                        @endforelse
                        <tr class="fw-semibold"><td>Total {{ strtolower($heading) }}</td><td class="text-end num">{{ Money::format($pnl[$type.'_total']) }}</td></tr>
                    </tbody>
                @endforeach
                <tfoot>
                    <tr class="fw-bold fs-5">
                        <td>{{ $pnl['profit'] < 0 ? 'Loss' : 'Profit' }}</td>
                        <td @class(['text-end num', 'text-danger-emphasis' => $pnl['profit'] < 0])>{{ Money::format(abs($pnl['profit'])) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </x-card>
    <p class="small text-body-secondary mt-2">
        From the books: issued invoices, approved expenses, driver pay{{ $vehicle ? ', only the entries linked to this vehicle (costs not tied to a vehicle are left out)' : '' }}.
        A cancelled invoice nets out in the period it was cancelled.
    </p>
</x-layouts::app>
