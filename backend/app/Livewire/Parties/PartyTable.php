<?php

namespace App\Livewire\Parties;

use App\Domain\Identity\Phone;
use App\Domain\Parties\Gstin;
use App\Domain\Parties\Models\Party;
use App\Livewire\DataTable\Column;
use App\Livewire\DataTable\DataTable;
use App\Livewire\DataTable\Filter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/** @extends DataTable<Party> */
class PartyTable extends DataTable
{
    protected string $permission = 'parties.view';

    protected string $defaultSort = 'name';

    protected string $defaultDirection = 'asc';

    protected string $emptyTitle = 'No customers or suppliers yet';

    protected string $emptyText = 'Add the people and businesses you work with. Bookings and invoices will use them.';

    protected function query(): Builder
    {
        return Party::query()
            ->when(($this->filters['role'] ?? null) !== 'archived', fn (Builder $q) => $q->whereNull('archived_at'));
    }

    protected function exportName(): string
    {
        return 'customers-and-suppliers';
    }

    protected function columns(): array
    {
        return [
            Column::make('name', 'Name')->sortable()
                ->format(fn (Party $p) => new HtmlString('<a href="'.e(route('parties.show', $p)).'" class="fw-medium">'.e($p->name).'</a>'
                    .($p->contact_person ? '<div class="small text-body-secondary">'.e($p->contact_person).'</div>' : '')))
                ->export(fn (Party $p) => $p->name),
            Column::make('role', 'Type')->format(fn (Party $p) => $p->roleLabel()),
            Column::make('phone', 'Mobile')->format(fn (Party $p) => $p->phone ? Phone::display($p->phone) : '—'),
            Column::make('email', 'Email')->format(fn (Party $p) => $p->email ?? '—')->hidden(),
            Column::make('gstin', 'GSTIN')->format(fn (Party $p) => $p->gstin ?? '—'),
            Column::make('state_code', 'State')->sortable()->format(fn (Party $p) => $p->stateName() ?? '—'),
            Column::make('contact_person', 'Contact person')->hidden(),
        ];
    }

    protected function filters(): array
    {
        return [
            Filter::make('role', 'Show', ['customer' => 'Customers', 'supplier' => 'Suppliers', 'archived' => 'Archived'],
                fn (Builder $q, string $v) => match ($v) {
                    'customer' => $q->where('is_customer', true),
                    'supplier' => $q->where('is_supplier', true),
                    default => $q->whereNotNull('archived_at'),
                }),
            Filter::make('kind', 'Kind', Party::KINDS, fn (Builder $q, string $v) => $q->where('kind', $v)),
        ];
    }

    /**
     * Name, contact person and email as typed; mobile numbers by digits; GSTIN without spaces.
     *
     * @param  Builder<Party>  $query
     */
    protected function applySearch(Builder $query, string $term): void
    {
        $like = $this->likePattern($term);
        $digits = (string) preg_replace('/\D/', '', $term);
        $gstin = Gstin::normalize($term);

        $query->where(fn (Builder $q) => $q
            ->where('name', 'like', $like)
            ->orWhere('contact_person', 'like', $like)
            ->orWhere('email', 'like', $like)
            ->when(strlen($digits) >= 4, fn (Builder $q) => $q->orWhere('phone', 'like', $this->likePattern($digits)))
            ->when(strlen($gstin) >= 4, fn (Builder $q) => $q->orWhere('gstin', 'like', $this->likePattern($gstin))));
    }

    protected function searchIsCustom(): bool
    {
        return true;
    }
}
