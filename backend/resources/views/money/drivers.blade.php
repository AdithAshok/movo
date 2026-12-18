@php use App\Support\Money; @endphp

<x-layouts::app title="Driver accounts">
    <x-page-header title="Driver accounts" />
    <p class="text-body-secondary">Trip pay and costs a driver paid are owed <em>to</em> them; customer money they collected is owed <em>by</em> them.</p>

    <x-card flush>
        @if ($drivers->isEmpty())
            <x-empty-state title="No drivers yet" icon="id-card">Add drivers to keep their accounts here.</x-empty-state>
        @else
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead><tr><th scope="col">Driver</th><th scope="col">Position</th><th scope="col" class="text-end">Amount</th></tr></thead>
                    <tbody>
                        @foreach ($drivers as $driver)
                            @php $balance = $balances[$driver->id] ?? 0; @endphp
                            <tr>
                                <td><a href="{{ route('money.drivers.show', $driver) }}" class="fw-medium">{{ $driver->name }}</a></td>
                                <td>{{ $balance < 0 ? 'Office owes the driver' : ($balance > 0 ? 'Driver holds office money' : 'Settled') }}</td>
                                <td @class(['text-end num', 'fw-semibold' => $balance !== 0])>{{ Money::format(abs($balance)) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>
</x-layouts::app>
