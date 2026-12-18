<?php

namespace App\Livewire\Fleet;

use App\Domain\Fleet\Enums\FuelType;
use App\Domain\Fleet\Enums\Lifecycle;
use App\Domain\Fleet\Enums\Ownership;
use App\Domain\Fleet\Enums\VehicleCategory;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\RegistrationNumber;
use App\Livewire\DataTable\Column;
use App\Livewire\DataTable\DataTable;
use App\Livewire\DataTable\Filter;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;

/** @extends DataTable<Vehicle> */
class VehicleTable extends DataTable
{
    protected string $permission = 'vehicles.view';

    protected string $defaultSort = 'registration_no';

    protected string $defaultDirection = 'asc';

    protected string $emptyTitle = 'No vehicles yet';

    protected string $emptyText = 'Add your first vehicle to keep its details, photos and documents in one place.';

    /** Archived vehicles stay out of the list unless the Status filter asks for them. */
    protected function query(): Builder
    {
        return Vehicle::query()->with('branch')->withDutyFlags()
            ->when(($this->filters['status'] ?? null) !== 'archived', fn (Builder $q) => $q->whereNull('archived_at'));
    }

    protected function exportName(): string
    {
        return 'vehicles';
    }

    protected function columns(): array
    {
        return [
            Column::make('registration_no', 'Registration')->sortable()
                ->format(fn (Vehicle $v) => new HtmlString('<a href="'.e(route('vehicles.show', $v)).'" class="fw-medium text-nowrap">'.e($v->displayRegistration()).'</a>'))
                ->export(fn (Vehicle $v) => $v->displayRegistration()),
            Column::make('model', 'Make and model')->sortable('make')
                ->format(fn (Vehicle $v) => $v->title()),
            Column::make('category', 'Type')->format(fn (Vehicle $v) => $v->category->label()),
            Column::make('seating_capacity', 'Seats')->sortable()->numeric()
                ->format(fn (Vehicle $v) => $v->seating_capacity.'+D'),
            Column::make('fuel_type', 'Fuel')->format(fn (Vehicle $v) => $v->fuel_type->label().($v->is_ac ? ' · AC' : '')),
            Column::make('ownership_type', 'Ownership')->format(fn (Vehicle $v) => $v->ownership_type->label())->hidden(),
            Column::make('status', 'Status')
                ->format(fn (Vehicle $v) => new HtmlString(Blade::render(
                    '<x-status :tone="$s->tone()" :icon="$s->icon()">{{ $s->label() }}</x-status>', ['s' => $v->status()])))
                ->export(fn (Vehicle $v) => $v->status()->label()),
            Column::make('manufacture_year', 'Year')->sortable()->numeric()->hidden(),
            Column::make('branch', 'Branch')->format(fn (Vehicle $v) => $v->branch->name ?? 'All branches')->hidden(),
            Column::make('purchase_price_minor', 'Purchase price')->sortable()->numeric()->hidden()
                ->format(fn (Vehicle $v) => Money::format($v->purchase_price_minor))
                ->export(fn (Vehicle $v) => $v->purchase_price_minor === null ? '' : Money::toInput($v->purchase_price_minor)),
        ];
    }

    /**
     * Make, model and variant as typed; registration numbers compact, so "KL 07" finds KL07AB1234.
     *
     * @param  Builder<Vehicle>  $query
     */
    protected function applySearch(Builder $query, string $term): void
    {
        $like = $this->likePattern($term);
        $registration = RegistrationNumber::normalize($term);

        $query->where(fn (Builder $q) => $q
            ->where('make', 'like', $like)
            ->orWhere('model', 'like', $like)
            ->orWhere('variant', 'like', $like)
            ->when($registration !== '', fn (Builder $q) => $q->orWhere('registration_no', 'like', $this->likePattern($registration))));
    }

    protected function searchIsCustom(): bool
    {
        return true;
    }

    protected function filters(): array
    {
        return [
            Filter::make('status', 'Status', [...Lifecycle::options(), 'archived' => 'Archived'],
                fn (Builder $q, string $v) => $v === 'archived' ? $q->whereNotNull('archived_at') : $q->where('lifecycle_status', $v)),
            Filter::make('category', 'Type', VehicleCategory::options(), fn (Builder $q, string $v) => $q->where('category', $v)),
            Filter::make('fuel_type', 'Fuel', FuelType::options(), fn (Builder $q, string $v) => $q->where('fuel_type', $v)),
            Filter::make('ownership_type', 'Ownership', Ownership::options(), fn (Builder $q, string $v) => $q->where('ownership_type', $v)),
        ];
    }
}
