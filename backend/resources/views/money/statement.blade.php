@php
    use App\Support\Money;
    use Illuminate\Support\Carbon;
    $show = fn (int $b) => Money::format(abs($b)).($b < 0 ? ' in advance' : '');
@endphp

<x-layouts::app :title="'Statement · '.$party->name">
    <x-report-header :title="'Statement of account · '.$party->name" :period="Carbon::parse($from)->format('d M Y').' to '.Carbon::parse($to)->format('d M Y')" />

    <form method="GET" class="d-flex flex-wrap align-items-end gap-2 mb-3 no-print">
        <div><x-input name="from" label="From" type="date" :value="$from" /></div>
        <div><x-input name="to" label="To" type="date" :value="$to" /></div>
        <div class="mb-3"><x-button type="submit" variant="secondary">Show</x-button></div>
    </form>

    <x-card flush>
        <div class="table-responsive">
            <table class="table mb-0 align-middle">
                <thead>
                    <tr><th scope="col">Date</th><th scope="col">Entry</th><th scope="col">Details</th><th scope="col" class="text-end">Charged</th><th scope="col" class="text-end">Paid</th><th scope="col" class="text-end">Balance</th></tr>
                </thead>
                <tbody>
                    <tr class="table-light"><td colspan="5">Brought forward</td><td class="text-end num">{{ $show($statement['opening']) }}</td></tr>
                    @forelse ($statement['lines'] as $line)
                        <tr>
                            <td class="text-nowrap">{{ Carbon::parse($line['date'])->format('d M Y') }}</td>
                            <td class="num"><a href="{{ route('money.entries.show', $line['entry_id']) }}">{{ $line['number'] }}</a></td>
                            <td>{{ $line['narration'] }}</td>
                            <td class="text-end num">{{ $line['debit'] ? Money::format($line['debit']) : '' }}</td>
                            <td class="text-end num">{{ $line['credit'] ? Money::format($line['credit']) : '' }}</td>
                            <td class="text-end num">{{ $show($line['balance']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-body-secondary">Nothing in this period.</td></tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr class="fw-bold"><td colspan="5">{{ $statement['closing'] < 0 ? 'Paid in advance' : 'Amount due' }}</td><td class="text-end num">{{ Money::format(abs($statement['closing'])) }}</td></tr>
                </tfoot>
            </table>
        </div>
    </x-card>
    <p class="small text-body-secondary mt-2 no-print">Print this page (Ctrl+P) to send it to the customer.</p>
</x-layouts::app>
