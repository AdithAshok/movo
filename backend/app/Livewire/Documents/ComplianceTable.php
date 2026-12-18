<?php

namespace App\Livewire\Documents;

use App\Domain\Documents\Documents;
use App\Domain\Documents\ExpiryStatus;
use App\Domain\Documents\Http\DocumentController;
use App\Domain\Documents\Models\Document;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\CurrentOrganization;
use App\Livewire\DataTable\Column;
use App\Livewire\DataTable\DataTable;
use App\Livewire\DataTable\Filter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;

/**
 * Documents > Compliance: every document of active vehicles and drivers, most urgent first.
 *
 * @extends DataTable<Document>
 */
class ComplianceTable extends DataTable
{
    protected string $permission = 'documents.view';

    // Ascending expiry puts documents with no date (missing) first, then expired, then expiring.
    protected string $defaultSort = 'expires_on';

    protected string $defaultDirection = 'asc';

    protected string $emptyTitle = 'No documents yet';

    protected string $emptyText = 'Required documents appear here as soon as you add a vehicle or a driver.';

    protected function query(): Builder
    {
        return Documents::ofActiveRecords()->with('documentable');
    }

    protected function exportName(): string
    {
        return 'documents';
    }

    private static function owner(Document $d): string
    {
        $owner = $d->documentable;

        return match (true) {
            $owner instanceof Vehicle => $owner->displayRegistration(),
            $owner instanceof Driver => $owner->name,
            default => '—',
        };
    }

    protected function columns(): array
    {
        return [
            Column::make('type', 'Document')->sortable()
                ->format(fn (Document $d) => new HtmlString('<a href="'.e(route('documents.show', $d)).'" class="fw-medium">'.e($d->label()).'</a>'))
                ->export(fn (Document $d) => $d->label()),
            Column::make('owner', 'For')
                ->format(fn (Document $d) => $d->documentable
                    ? new HtmlString('<a href="'.e(DocumentController::ownerUrl($d->documentable)).'">'.e(self::owner($d)).'</a>')
                    : '—')
                ->export(fn (Document $d) => self::owner($d)),
            Column::make('number', 'Number')->format(fn (Document $d) => $d->number ?? '—'),
            Column::make('expires_on', 'Valid until')->sortable()
                ->format(fn (Document $d) => $d->definition()['expires'] ? ($d->expires_on?->format('d M Y') ?? '—') : 'No expiry')
                ->export(fn (Document $d) => $d->expires_on?->format('Y-m-d') ?? ''),
            Column::make('status', 'Status')
                ->format(function (Document $d) {
                    $s = $d->status();

                    return new HtmlString(Blade::render('<x-status :tone="$s->tone()" :icon="$s->icon()">{{ $s->label() }}</x-status>', ['s' => $s]));
                })
                ->export(fn (Document $d) => $d->status()->label()),
            Column::make('copy', 'Copy')->format(fn (Document $d) => $d->hasCopy() ? ($d->verified_at ? 'Verified' : 'Uploaded') : 'Not uploaded'),
        ];
    }

    protected function filters(): array
    {
        $today = app(CurrentOrganization::class)->today();
        $types = [];
        foreach (config('documents') as $definitions) {
            foreach ($definitions as $type => $definition) {
                $types[$type] = $definition['label'];
            }
        }

        return [
            Filter::make('status', 'Status', ExpiryStatus::options(),
                fn (Builder $q, string $v) => Documents::whereStatus($q, ExpiryStatus::from($v), $today)),
            Filter::make('for', 'For', ['vehicle' => 'Vehicles', 'driver' => 'Drivers'],
                fn (Builder $q, string $v) => $q->where('documentable_type', $v)),
            Filter::make('type', 'Document', $types, fn (Builder $q, string $v) => $q->where('type', $v)),
        ];
    }
}
