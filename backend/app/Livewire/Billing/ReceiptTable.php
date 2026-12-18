<?php

namespace App\Livewire\Billing;

use App\Domain\Billing\Models\Receipt;
use App\Livewire\DataTable\Column;
use App\Livewire\DataTable\DataTable;
use App\Livewire\DataTable\Filter;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/** @extends DataTable<Receipt> */
class ReceiptTable extends DataTable
{
    protected string $permission = 'billing.view';

    protected string $defaultSort = 'received_on';

    protected string $defaultDirection = 'desc';

    protected string $emptyTitle = 'No payments recorded yet';

    protected string $emptyText = 'Record advances and payments from the booking or customer page.';

    protected function query(): Builder
    {
        return Receipt::query()->with(['customer', 'booking', 'account', 'collector']);
    }

    protected function exportName(): string
    {
        return 'receipts';
    }

    protected function columns(): array
    {
        return [
            Column::make('number', 'Receipt')->sortable()
                ->format(fn (Receipt $r) => new HtmlString('<a href="'.e(route('receipts.show', $r)).'" class="fw-medium text-nowrap">'.e($r->number).'</a>'))
                ->export(fn (Receipt $r) => $r->number),
            Column::make('received_on', 'Date')->sortable()
                ->format(fn (Receipt $r) => $r->received_on->format('d M Y'))->export(fn (Receipt $r) => $r->received_on->toDateString()),
            Column::make('customer', 'From')->format(fn (Receipt $r) => $r->customer->name ?? '—'),
            Column::make('booking', 'Booking')->format(fn (Receipt $r) => $r->booking->number ?? '—'),
            Column::make('amount_minor', 'Amount')->sortable()->numeric()
                ->format(fn (Receipt $r) => Money::format($r->amount_minor))->export(fn (Receipt $r) => Money::toInput($r->amount_minor)),
            Column::make('method', 'How')->format(fn (Receipt $r) => Receipt::METHODS[$r->method] ?? $r->method),
            Column::make('held', 'Where it is')->format(fn (Receipt $r) => $r->heldBy()),
            Column::make('status', 'Status')->format(fn (Receipt $r) => $r->isCancelled() ? 'Cancelled' : 'Received'),
        ];
    }

    protected function filters(): array
    {
        return [
            Filter::make('status', 'Status', ['received' => 'Received', 'cancelled' => 'Cancelled'], fn (Builder $q, string $v) => $q->where('status', $v)),
            Filter::make('with_driver', 'Held by', ['driver' => 'A driver (not handed over)', 'account' => 'A money account'],
                fn (Builder $q, string $v) => $v === 'driver' ? $q->whereNotNull('collected_by_driver_id') : $q->whereNotNull('account_id')),
        ];
    }

    /**
     * Receipt number, booking number, customer name or reference.
     *
     * @param  Builder<Receipt>  $query
     */
    protected function applySearch(Builder $query, string $term): void
    {
        $like = $this->likePattern($term);
        $query->where(fn (Builder $q) => $q->where('number', 'like', $like)->orWhere('reference', 'like', $like)
            ->orWhereHas('booking', fn (Builder $b) => $b->where('number', 'like', $like))
            ->orWhereHas('customer', fn (Builder $c) => $c->where('name', 'like', $like)));
    }

    protected function searchIsCustom(): bool
    {
        return true;
    }
}
