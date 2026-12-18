@php
    use App\Domain\Ledger\Models\Account;
    use App\Support\Money;
    $rows = $accounts->map(function (Account $a) use ($totals) {
        $net = ($totals[$a->id]['debits'] ?? 0) - ($totals[$a->id]['credits'] ?? 0);
        return ['account' => $a, 'debit' => max($net, 0), 'credit' => max(-$net, 0)];
    });
    $debitTotal = $rows->sum('debit');
    $creditTotal = $rows->sum('credit');
@endphp

<x-layouts::app title="Trial balance">
    <x-report-header title="Trial balance" :period="'As of '.\Illuminate\Support\Carbon::parse($asOf)->format('d M Y')" />

    <form method="GET" class="d-flex flex-wrap align-items-end gap-2 mb-3 no-print">
        <div><x-input name="as_of" label="As of" type="date" :value="$asOf" /></div>
        <div class="mb-3"><x-button type="submit" variant="secondary">Show</x-button></div>
    </form>

    @if ($debitTotal !== $creditTotal)
        <div class="alert alert-danger" role="alert">Debits and credits differ by {{ Money::format(abs($debitTotal - $creditTotal)) }}. This should never happen: tell support.</div>
    @endif

    <x-card flush>
        <div class="table-responsive">
            <table class="table mb-0 align-middle">
                <thead><tr><th scope="col">Code</th><th scope="col">Account</th><th scope="col">Type</th><th scope="col" class="text-end">Debit</th><th scope="col" class="text-end">Credit</th></tr></thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td class="num">{{ $row['account']->code }}</td>
                            <td><a href="{{ route('money.accounts.show', $row['account']) }}">{{ $row['account']->name }}</a></td>
                            <td>{{ Account::TYPES[$row['account']->type] }}</td>
                            <td class="text-end num">{{ $row['debit'] ? Money::format($row['debit']) : '' }}</td>
                            <td class="text-end num">{{ $row['credit'] ? Money::format($row['credit']) : '' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-body-secondary">Nothing recorded yet.</td></tr>
                    @endforelse
                </tbody>
                <tfoot><tr class="fw-semibold"><td colspan="3">Total</td><td class="text-end num">{{ Money::format($debitTotal) }}</td><td class="text-end num">{{ Money::format($creditTotal) }}</td></tr></tfoot>
            </table>
        </div>
    </x-card>
</x-layouts::app>
