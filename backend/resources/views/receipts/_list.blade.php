{{-- Receipts of a booking or customer. Needs $receipts (with account and collector loaded). --}}
@if ($receipts->isNotEmpty())
    <x-card title="Payments received" flush class="mb-4">
        <ul class="list-group list-group-flush">
            @foreach ($receipts as $receipt)
                <li class="list-group-item d-flex justify-content-between align-items-center gap-2">
                    <span>
                        <a href="{{ route('receipts.show', $receipt) }}" @class(['text-decoration-line-through' => $receipt->isCancelled()])>{{ $receipt->number }}</a>
                        <span class="small text-body-secondary">· {{ $receipt->received_on->format('d M') }} · {{ $receipt->heldBy() }}</span>
                    </span>
                    <span class="d-flex align-items-center gap-2">
                        <span @class(['num', 'text-decoration-line-through text-body-secondary' => $receipt->isCancelled()])>{{ \App\Support\Money::format($receipt->amount_minor) }}</span>
                        @if ($receipt->isCancelled())<x-status tone="neutral" icon="circle-x">Cancelled</x-status>@endif
                    </span>
                </li>
            @endforeach
        </ul>
    </x-card>
@endif
