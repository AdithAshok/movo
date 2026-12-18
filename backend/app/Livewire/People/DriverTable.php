<?php

namespace App\Livewire\People;

use App\Domain\Documents\ExpiryStatus;
use App\Domain\Identity\Phone;
use App\Domain\People\Enums\DriverStatus;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\CurrentOrganization;
use App\Livewire\DataTable\Column;
use App\Livewire\DataTable\DataTable;
use App\Livewire\DataTable\Filter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;

/** @extends DataTable<Driver> */
class DriverTable extends DataTable
{
    protected string $permission = 'drivers.view';

    protected string $defaultSort = 'name';

    protected string $defaultDirection = 'asc';

    protected string $emptyTitle = 'No drivers yet';

    protected string $emptyText = 'Add your drivers to track their licences and give them the MOVO app.';

    protected function query(): Builder
    {
        return Driver::query()->with('branch')
            ->when(($this->filters['status'] ?? null) !== 'archived', fn (Builder $q) => $q->whereNull('archived_at'));
    }

    protected function exportName(): string
    {
        return 'drivers';
    }

    private static function badge(string $tone, string $icon, string $label): HtmlString
    {
        return new HtmlString(Blade::render('<x-status :tone="$t" :icon="$i">{{ $l }}</x-status>', ['t' => $tone, 'i' => $icon, 'l' => $label]));
    }

    protected function columns(): array
    {
        return [
            Column::make('name', 'Name')->sortable()
                ->format(fn (Driver $d) => new HtmlString('<a href="'.e(route('drivers.show', $d)).'" class="fw-medium">'.e($d->name).'</a>'))
                ->export(fn (Driver $d) => $d->name),
            Column::make('phone', 'Mobile')->format(fn (Driver $d) => Phone::display($d->phone)),
            Column::make('licence_no', 'Licence')->format(fn (Driver $d) => $d->licence_no ?? '—'),
            Column::make('licence_expiry', 'Licence expiry')->sortable()
                ->format(function (Driver $d) {
                    $status = $d->licenceStatus();
                    $date = $d->licence_expiry?->format('d M Y');

                    return new HtmlString(($date ? e($date).' ' : '').self::badge($status->tone(), $status->icon(), $status->label())->toHtml());
                })
                ->export(fn (Driver $d) => trim(($d->licence_expiry?->format('Y-m-d') ?? '').' '.$d->licenceStatus()->label())),
            Column::make('status', 'Status')->format(fn (Driver $d) => $d->archived_at
                ? self::badge('neutral', 'archive', 'Archived')
                : self::badge($d->status->tone(), $d->status->icon(), $d->status->label()))
                ->export(fn (Driver $d) => $d->archived_at ? 'Archived' : $d->status->label()),
            Column::make('app', 'App access')->format(fn (Driver $d) => $d->user_id ? 'Yes' : 'No')->hidden(),
            Column::make('licence_class', 'Licence class')->hidden(),
            Column::make('branch', 'Branch')->format(fn (Driver $d) => $d->branch->name ?? 'All branches')->hidden(),
        ];
    }

    protected function filters(): array
    {
        $today = app(CurrentOrganization::class)->today();
        $warn = $today->addDays(ExpiryStatus::WARN_DAYS)->toDateString();

        return [
            Filter::make('status', 'Status', [...DriverStatus::options(), 'archived' => 'Archived'],
                fn (Builder $q, string $v) => $v === 'archived' ? $q->whereNotNull('archived_at') : $q->where('status', $v)),
            Filter::make('licence', 'Licence', ExpiryStatus::options(), fn (Builder $q, string $v) => match ($v) {
                'missing' => $q->whereNull('licence_expiry'),
                'expired' => $q->where('licence_expiry', '<', $today->toDateString()),
                'expiring' => $q->whereBetween('licence_expiry', [$today->toDateString(), $warn]),
                default => $q->where('licence_expiry', '>', $warn),
            }),
        ];
    }

    /**
     * Name and licence as typed; mobile numbers by their digits, so "98470 12345" matches.
     *
     * @param  Builder<Driver>  $query
     */
    protected function applySearch(Builder $query, string $term): void
    {
        $like = $this->likePattern($term);
        $digits = preg_replace('/\D/', '', $term);
        $licence = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $term));

        $query->where(fn (Builder $q) => $q
            ->where('name', 'like', $like)
            ->when(strlen((string) $digits) >= 4, fn (Builder $q) => $q->orWhere('phone', 'like', $this->likePattern((string) $digits)))
            ->when($licence !== '', fn (Builder $q) => $q->orWhere('licence_no', 'like', $this->likePattern($licence))));
    }

    protected function searchIsCustom(): bool
    {
        return true;
    }
}
