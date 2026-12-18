@php
    use App\Support\Money;
    $sections = ['asset' => 'Assets: what the business has and is owed', 'liability' => 'Liabilities: what the business owes', 'equity' => 'Capital and profit'];
    $difference = $sheet['totals']['asset'] - $sheet['totals']['liability'] - $sheet['totals']['equity'];
@endphp

<x-layouts::app title="Balance sheet">
    <x-report-header title="Balance sheet" :period="'As of '.\Illuminate\Support\Carbon::parse($asOf)->format('d M Y')" />

    <form method="GET" class="d-flex flex-wrap align-items-end gap-2 mb-3 no-print">
        <div><x-input name="as_of" label="As of" type="date" :value="$asOf" /></div>
        <div class="mb-3"><x-button type="submit" variant="secondary">Show</x-button></div>
    </form>

    @if ($difference !== 0)
        <div class="alert alert-danger" role="alert">Assets differ from liabilities plus capital by {{ Money::format(abs($difference)) }}. This should never happen: tell support.</div>
    @endif

    <x-card flush>
        <div class="table-responsive">
            <table class="table mb-0 align-middle">
                <thead><tr><th scope="col">Item</th><th scope="col" class="text-end">Amount</th></tr></thead>
                @foreach ($sections as $type => $heading)
                    <tbody>
                        <tr class="table-light"><th scope="rowgroup" colspan="2">{{ $heading }}</th></tr>
                        @forelse ($sheet[$type] as $row)
                            <tr>
                                <td class="ps-4">@if ($row['account'])<a href="{{ route('money.accounts.show', $row['account']) }}">{{ $row['label'] }}</a>@else{{ $row['label'] }}@endif</td>
                                <td @class(['text-end num', 'text-danger-emphasis' => $row['amount'] < 0])>{{ Money::format($row['amount']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="ps-4 text-body-secondary">Nothing.</td></tr>
                        @endforelse
                        <tr class="fw-semibold"><td>Total</td><td class="text-end num">{{ Money::format($sheet['totals'][$type]) }}</td></tr>
                    </tbody>
                @endforeach
                <tfoot>
                    <tr class="fw-bold"><td>Liabilities + capital and profit</td><td class="text-end num">{{ Money::format($sheet['totals']['liability'] + $sheet['totals']['equity']) }}</td></tr>
                </tfoot>
            </table>
        </div>
    </x-card>
    <p class="small text-body-secondary mt-2">
        Customers who paid in advance and drivers the business owes are shown as liabilities. "Profit not yet closed into capital" is all profit
        since the books started: MOVO does not post year-end closing entries, so your accountant may split it into earlier years and this year.
    </p>
</x-layouts::app>
