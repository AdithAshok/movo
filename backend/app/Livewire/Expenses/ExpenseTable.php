<?php

namespace App\Livewire\Expenses;

use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Ledger\Models\MoneyCategory;
use App\Livewire\DataTable\Column;
use App\Livewire\DataTable\DataTable;
use App\Livewire\DataTable\Filter;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;

/** @extends DataTable<Expense> */
class ExpenseTable extends DataTable
{
    protected string $permission = 'expenses.view';

    protected string $defaultSort = 'spent_on';

    protected string $defaultDirection = 'desc';

    protected string $emptyTitle = 'No expenses yet';

    protected string $emptyText = 'Drivers add tolls, fuel and parking from their phone; you can also record them here.';

    protected function query(): Builder
    {
        return Expense::query()->with(['vehicle', 'duty', 'driver']);
    }

    protected function exportName(): string
    {
        return 'expenses';
    }

    protected function columns(): array
    {
        return [
            Column::make('spent_on', 'Date')->sortable()
                ->format(fn (Expense $e) => new HtmlString('<a href="'.e(route('expenses.show', $e)).'" class="fw-medium text-nowrap">'.e($e->spent_on->format('d M Y')).'</a>'))
                ->export(fn (Expense $e) => $e->spent_on->toDateString()),
            Column::make('category', 'Category')->format(fn (Expense $e) => $e->categoryName()),
            Column::make('amount_minor', 'Amount')->sortable()->numeric()
                ->format(fn (Expense $e) => Money::format($e->amount_minor))
                ->export(fn (Expense $e) => Money::toInput($e->amount_minor)),
            Column::make('vehicle', 'Vehicle')->format(fn (Expense $e) => $e->vehicle?->displayRegistration() ?? '—'),
            Column::make('duty', 'Duty')->format(fn (Expense $e) => $e->duty->number ?? '—'),
            Column::make('driver', 'Driver')->format(fn (Expense $e) => $e->driver->name ?? '—'),
            Column::make('paid_by', 'Paid by')->format(fn (Expense $e) => $e->paid_by === 'driver' ? 'Driver' : 'Office'),
            Column::make('billable', 'Charge customer')->format(fn (Expense $e) => $e->billable ? 'Yes' : 'No'),
            Column::make('receipt', 'Receipt')->format(fn (Expense $e) => $e->receipt_path ? 'Yes' : 'None'),
            Column::make('status', 'Status')
                ->format(fn (Expense $e) => new HtmlString(Blade::render('<x-status :tone="$s->tone()" :icon="$s->icon()">{{ $s->label() }}</x-status>', ['s' => $e->status])))
                ->export(fn (Expense $e) => $e->status->label()),
            Column::make('description', 'Description')->hidden(),
        ];
    }

    protected function filters(): array
    {
        return [
            Filter::make('status', 'Status', ExpenseStatus::options(), fn (Builder $q, string $v) => $q->where('status', $v)),
            Filter::make('category', 'Category', MoneyCategory::options('expense'), fn (Builder $q, string $v) => $q->where('category', $v)),
            Filter::make('paid_by', 'Paid by', ['driver' => 'Driver', 'office' => 'Office'], fn (Builder $q, string $v) => $q->where('paid_by', $v)),
        ];
    }

    /**
     * Description or duty number.
     *
     * @param  Builder<Expense>  $query
     */
    protected function applySearch(Builder $query, string $term): void
    {
        $like = $this->likePattern($term);
        $query->where(fn (Builder $q) => $q->where('description', 'like', $like)
            ->orWhereHas('duty', fn (Builder $d) => $d->where('number', 'like', $like)));
    }

    protected function searchIsCustom(): bool
    {
        return true;
    }
}
