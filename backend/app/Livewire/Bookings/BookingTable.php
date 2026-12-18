<?php

namespace App\Livewire\Bookings;

use App\Domain\Bookings\Enums\BookingStatus;
use App\Domain\Bookings\Models\Booking;
use App\Domain\Tenancy\CurrentOrganization;
use App\Livewire\DataTable\Column;
use App\Livewire\DataTable\DataTable;
use App\Livewire\DataTable\Filter;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;

/** @extends DataTable<Booking> */
class BookingTable extends DataTable
{
    protected string $permission = 'bookings.view';

    protected string $defaultSort = 'pickup_at';

    protected string $defaultDirection = 'desc';

    protected string $emptyTitle = 'No bookings yet';

    protected string $emptyText = 'Record an enquiry when a customer calls, then send them a quote.';

    protected function query(): Builder
    {
        return Booking::query()->with(['customer', 'stops', 'acceptedQuotation']);
    }

    protected function exportName(): string
    {
        return 'bookings';
    }

    protected function columns(): array
    {
        $timezone = app(CurrentOrganization::class)->get()->timezone;

        return [
            Column::make('number', 'Booking')->sortable()
                ->format(fn (Booking $b) => new HtmlString('<a href="'.e(route('bookings.show', $b)).'" class="fw-medium text-nowrap">'.e($b->number).'</a>'))
                ->export(fn (Booking $b) => $b->number),
            Column::make('customer', 'Customer')->format(fn (Booking $b) => $b->customer->name ?? '—'),
            Column::make('pickup_at', 'Pickup')->sortable()
                ->format(fn (Booking $b) => $b->pickup_at->copy()->timezone($timezone)->format('d M Y, H:i'))
                ->export(fn (Booking $b) => $b->pickup_at->copy()->timezone($timezone)->format('Y-m-d H:i')),
            Column::make('route', 'Route')->format(fn (Booking $b) => $b->route()),
            Column::make('status', 'Status')
                ->format(fn (Booking $b) => new HtmlString(Blade::render('<x-status :tone="$s->tone()" :icon="$s->icon()">{{ $s->label() }}</x-status>', ['s' => $b->status])))
                ->export(fn (Booking $b) => $b->status->label()),
            Column::make('amount', 'Agreed amount')->numeric()
                ->format(fn (Booking $b) => $b->acceptedQuotation ? Money::format($b->acceptedQuotation->total_minor) : '—')
                ->export(fn (Booking $b) => $b->acceptedQuotation ? Money::toInput($b->acceptedQuotation->total_minor) : ''),
            Column::make('passengers', 'Passengers')->numeric()->hidden(),
        ];
    }

    protected function filters(): array
    {
        $now = now()->toDateTimeString();

        return [
            Filter::make('status', 'Status', BookingStatus::options(), fn (Builder $q, string $v) => $q->where('status', $v)),
            Filter::make('when', 'When', ['upcoming' => 'Upcoming', 'past' => 'Past'],
                fn (Builder $q, string $v) => $v === 'upcoming' ? $q->where('return_at', '>=', $now) : $q->where('return_at', '<', $now)),
        ];
    }

    /**
     * Booking number, customer name or phone digits, and places.
     *
     * @param  Builder<Booking>  $query
     */
    protected function applySearch(Builder $query, string $term): void
    {
        $like = $this->likePattern($term);
        $digits = (string) preg_replace('/\D/', '', $term);

        $query->where(fn (Builder $q) => $q
            ->where('number', 'like', $like)
            ->orWhere('pickup_location', 'like', $like)
            ->orWhere('drop_location', 'like', $like)
            ->orWhereHas('stops', fn (Builder $s) => $s->where('place', 'like', $like))
            ->orWhereHas('customer', fn (Builder $c) => $c->where('name', 'like', $like)
                ->when(strlen($digits) >= 4, fn (Builder $c) => $c->orWhere('phone', 'like', $this->likePattern($digits)))));
    }

    protected function searchIsCustom(): bool
    {
        return true;
    }
}
