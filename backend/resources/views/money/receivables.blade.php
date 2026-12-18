@php
    use App\Domain\Reports\Statements;
    use App\Support\Money;
    $totals = array_fill_keys(array_keys(Statements::AGES), 0);
    foreach ($rows as $row) {
        foreach ($row['buckets'] as $label => $amount) {
            $totals[$label] += $amount;
        }
    }
@endphp

<x-layouts::app title="Customers who owe">
    <x-report-header title="Customers who owe, by age" :period="'As of '.\Illuminate\Support\Carbon::parse($asOf)->format('d M Y')" />

    <form method="GET" class="d-flex flex-wrap align-items-end gap-2 mb-3 no-print">
        <div><x-input name="as_of" label="As of" type="date" :value="$asOf" /></div>
        <div class="mb-3"><x-button type="submit" variant="secondary">Show</x-button></div>
    </form>

    <x-card flush>
        <div class="table-responsive">
            <table class="table mb-0 align-middle">
                <thead>
                    <tr>
                        <th scope="col">Customer</th>
                        @foreach (array_keys(Statements::AGES) as $label)<th scope="col" class="text-end">{{ $label }}</th>@endforeach
                        <th scope="col" class="text-end">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td><a href="{{ route('money.statement', $row['party']) }}">{{ $row['party']->name }}</a></td>
                            @foreach ($row['buckets'] as $label => $amount)
                                <td @class(['text-end num', 'text-danger-emphasis fw-semibold' => $amount > 0 && $label !== array_key_first(Statements::AGES)])>{{ $amount ? Money::format($amount) : '' }}</td>
                            @endforeach
                            <td class="text-end num fw-semibold">{{ Money::format($row['total']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ count(Statements::AGES) + 2 }}" class="text-body-secondary">No customer owes anything.</td></tr>
                    @endforelse
                </tbody>
                @if ($rows)
                    <tfoot class="fw-semibold">
                        <tr>
                            <td>Total</td>
                            @foreach ($totals as $amount)<td class="text-end num">{{ Money::format($amount) }}</td>@endforeach
                            <td class="text-end num">{{ Money::format(array_sum($totals)) }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </x-card>
    <p class="small text-body-secondary mt-2">Receipts are not matched to invoices, so what a customer owes counts against their newest invoices first. Age is days since the invoice date.</p>
</x-layouts::app>
