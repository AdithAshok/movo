@php
    use App\Domain\Ledger\Models\Account;
    use App\Support\Money;
    $sign = $account->isDebitNormal() ? 1 : -1;
@endphp

<x-layouts::app :title="$account->name">
    <x-report-header :title="'Statement: '.$account->name"
        :period="$account->code.' · '.($account->money_kind ? Account::MONEY_KINDS[$account->money_kind] : Account::TYPES[$account->type])" />
    <p class="mb-4">Balance <span @class(['h3 num ms-2', 'text-danger-emphasis' => $balance < 0])>{{ Money::format($balance) }}</span></p>

    <x-session-status class="mb-4" />
    <x-error-summary class="mb-4" />

    <x-card flush class="mb-4">
        @if ($lines->isEmpty())
            <x-empty-state title="Nothing recorded yet" icon="receipt">Entries appear here as money moves through this account.</x-empty-state>
        @else
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead>
                        <tr><th scope="col">Date</th><th scope="col">Entry</th><th scope="col">Details</th>
                            <th scope="col" class="text-end">{{ $account->isDebitNormal() ? 'In' : 'Debit' }}</th>
                            <th scope="col" class="text-end">{{ $account->isDebitNormal() ? 'Out' : 'Credit' }}</th>
                            <th scope="col" class="text-end">Balance</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($lines as $line)
                            <tr>
                                <td class="text-nowrap">{{ \Illuminate\Support\Carbon::parse($line->entry_date)->format('d M Y') }}</td>
                                <td class="text-nowrap"><a href="{{ route('money.entries.show', $line->journal_entry_id) }}">{{ $line->number }}</a></td>
                                <td>{{ $line->narration }}</td>
                                <td class="text-end num">{{ $line->debit_minor ? Money::format($line->debit_minor) : '' }}</td>
                                <td class="text-end num">{{ $line->credit_minor ? Money::format($line->credit_minor) : '' }}</td>
                                <td class="text-end num">{{ Money::format($sign * (int) $line->running) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>
    {{ $lines->links() }}

    @if ($account->money_kind)
        @can('money.manage')
            <details class="mt-4 no-print" style="max-width: 480px" @if ($errors->has('opening_balance')) open @endif>
                <summary>Correct the opening balance</summary>
                <form method="POST" action="{{ route('money.accounts.opening', $account) }}" class="mt-3" novalidate>
                    @csrf
                    <x-input name="opening_balance" label="Balance when the books start" prefix="₹" inputmode="decimal" class="num" required
                        help="The old opening entry is reversed and a new one posted; nothing is deleted." />
                    <x-button type="submit" variant="secondary">Update opening balance</x-button>
                </form>
            </details>
        @endcan
    @endif
</x-layouts::app>
