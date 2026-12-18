<?php

namespace App\Livewire\Billing;

use App\Domain\Billing\Models\Invoice;
use App\Livewire\DataTable\Column;
use App\Livewire\DataTable\DataTable;
use App\Livewire\DataTable\Filter;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/** @extends DataTable<Invoice> */
class InvoiceTable extends DataTable
{
    protected string $permission = 'billing.view';

    protected string $defaultSort = 'invoice_date';

    protected string $defaultDirection = 'desc';

    protected string $emptyTitle = 'No invoices yet';

    protected string $emptyText = 'Invoice a confirmed booking from its page: MOVO drafts it from the quote and the km driven.';

    protected function query(): Builder
    {
        return Invoice::query()->with(['customer', 'booking']);
    }

    protected function exportName(): string
    {
        return 'invoices';
    }

    protected function columns(): array
    {
        return [
            Column::make('number', 'Invoice')->sortable()
                ->format(fn (Invoice $i) => new HtmlString('<a href="'.e(route('invoices.show', $i)).'" class="fw-medium text-nowrap">'.e($i->number).'</a>'))
                ->export(fn (Invoice $i) => $i->number),
            Column::make('invoice_date', 'Date')->sortable()
                ->format(fn (Invoice $i) => $i->invoice_date->format('d M Y'))->export(fn (Invoice $i) => $i->invoice_date->toDateString()),
            Column::make('customer', 'Customer')->format(fn (Invoice $i) => $i->customer->name ?? '—'),
            Column::make('booking', 'Booking')->format(fn (Invoice $i) => $i->booking->number ?? '—'),
            Column::make('total_minor', 'Total')->sortable()->numeric()
                ->format(fn (Invoice $i) => Money::format($i->total_minor))->export(fn (Invoice $i) => Money::toInput($i->total_minor)),
            Column::make('status', 'Status')->format(fn (Invoice $i) => $i->isCancelled() ? 'Cancelled' : 'Issued'),
            Column::make('due_date', 'Due by')->hidden()->format(fn (Invoice $i) => $i->due_date?->format('d M Y') ?? '—'),
        ];
    }

    protected function filters(): array
    {
        return [
            Filter::make('status', 'Status', ['issued' => 'Issued', 'cancelled' => 'Cancelled'], fn (Builder $q, string $v) => $q->where('status', $v)),
        ];
    }

    /**
     * Invoice number, booking number or customer name.
     *
     * @param  Builder<Invoice>  $query
     */
    protected function applySearch(Builder $query, string $term): void
    {
        $like = $this->likePattern($term);
        $query->where(fn (Builder $q) => $q->where('number', 'like', $like)
            ->orWhereHas('booking', fn (Builder $b) => $b->where('number', 'like', $like))
            ->orWhereHas('customer', fn (Builder $c) => $c->where('name', 'like', $like)));
    }

    protected function searchIsCustom(): bool
    {
        return true;
    }
}
