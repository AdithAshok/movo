<?php

namespace App\Livewire\Bookings;

use App\Domain\Bookings\Enums\BookingStatus;
use App\Domain\Bookings\Models\Booking;
use App\Domain\Bookings\Models\Quotation;
use App\Domain\Bookings\Models\RateCard;
use App\Domain\Bookings\QuoteCalculator;
use App\Domain\Tenancy\CurrentOrganization;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Makes the next quote version for a booking. Amounts are typed in rupees and checked on the
 * server; the preview and the saved quote use the same calculator.
 */
class QuoteBuilder extends Component
{
    #[Locked]
    public int $bookingId;

    public ?int $rateCardId = null;

    public string $basis = 'trip';

    public string $base = '';

    public string $includedKm = '';

    public string $extraKm = '';

    public string $estimatedKm = '';

    public string $days = '1';

    public string $nights = '0';

    public string $bata = '';

    public string $nightHalt = '';

    public string $permit = '';

    public string $discount = '';

    public string $validUntil = '';

    public string $terms = "Toll, parking and permits are charged at actuals.\nThe km count runs from our garage and back.";

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('bookings.manage'), 403);
    }

    public function mount(Booking $booking): void
    {
        $this->bookingId = $booking->id;
        $timezone = app(CurrentOrganization::class)->get()->timezone;
        $this->days = (string) $booking->days($timezone);
        $this->nights = (string) max(0, $booking->days($timezone) - 1);
        $this->validUntil = app(CurrentOrganization::class)->today()->addDays(7)->toDateString();

        $previous = $booking->quotations()->first();
        if ($previous) {
            $this->fillFrom($previous->toArray());
            $this->terms = (string) $previous->terms;
        } elseif ($card = $this->rateCards()->firstWhere('vehicle_category', $booking->vehicle_category) ?? $this->rateCards()->first()) {
            $this->rateCardId = $card->id;
            $this->fillFrom($card->toArray());
        }
        if (! $previous && ($plannedKm = session()->pull("plan_km.{$booking->id}"))) {
            $this->estimatedKm = (string) $plannedKm;   // made from the trip planner
        }
    }

    public function updatedRateCardId(): void
    {
        if ($card = $this->rateCards()->firstWhere('id', $this->rateCardId)) {
            $this->fillFrom($card->toArray());
        }
    }

    /** @param array<string, mixed> $source rate card or previous quote */
    private function fillFrom(array $source): void
    {
        $this->basis = $source['basis'];
        $this->base = Money::toInput($source['base_minor']);
        $this->includedKm = (string) $source['included_km'];
        $this->extraKm = Money::toInput($source['extra_km_minor']);
        $this->bata = Money::toInput($source['driver_bata_minor']);
        $this->nightHalt = Money::toInput($source['night_halt_minor']);
        $this->estimatedKm = (string) ($source['estimated_km'] ?? $this->estimatedKm);
    }

    /** @return Collection<int, RateCard> */
    private function rateCards(): Collection
    {
        return RateCard::where('is_active', true)->orderBy('name')->get();
    }

    /**
     * Inputs in paise / whole numbers; empty money fields count as zero.
     *
     * @return array{basis: string, base_minor: int, included_km: int, extra_km_minor: int, estimated_km: int,
     *   days: int, nights: int, driver_bata_minor: int, night_halt_minor: int, permit_minor: int, discount_minor: int}
     */
    private function inputs(): array
    {
        $minor = fn (string $v) => $v === '' ? 0 : (Money::toMinor($v) ?? 0);

        return [
            'basis' => $this->basis === 'day' ? 'day' : 'trip',
            'base_minor' => $minor($this->base),
            'included_km' => max(0, (int) $this->includedKm),
            'extra_km_minor' => $minor($this->extraKm),
            'estimated_km' => max(0, (int) $this->estimatedKm),
            'days' => max(1, (int) $this->days),
            'nights' => max(0, (int) $this->nights),
            'driver_bata_minor' => $minor($this->bata),
            'night_halt_minor' => $minor($this->nightHalt),
            'permit_minor' => $minor($this->permit),
            'discount_minor' => $minor($this->discount),
        ];
    }

    public function save(): void
    {
        $money = fn (bool $required) => [$required ? 'required' : 'nullable', 'regex:/^[\d,]{1,16}(\.\d{1,2})?$/'];
        $this->validate([
            'basis' => ['required', 'in:trip,day'],
            'base' => $money(true),
            'includedKm' => ['required', 'integer', 'between:0,100000'],
            'extraKm' => $money(true),
            'estimatedKm' => ['required', 'integer', 'between:1,100000'],
            'days' => ['required', 'integer', 'between:1,365'],
            'nights' => ['required', 'integer', 'between:0,365', 'lte:days'],
            'bata' => $money(false),
            'nightHalt' => $money(false),
            'permit' => $money(false),
            'discount' => $money(false),
            'validUntil' => ['nullable', 'date'],
            'terms' => ['nullable', 'string', 'max:2000'],
        ], [
            'regex' => 'Enter an amount in rupees, for example 4000 or 23.50.',
            'nights.lte' => 'Nights cannot be more than days.',
        ], [
            'base' => 'base fare', 'includedKm' => 'included km', 'extraKm' => 'extra km rate', 'estimatedKm' => 'estimated km',
            'nightHalt' => 'night halt', 'validUntil' => 'valid until',
        ]);

        $inputs = $this->inputs();
        $result = QuoteCalculator::calculate($inputs);
        if ($result['total_minor'] < 0) {
            $this->addError('discount', 'The discount is larger than the quote.');

            return;
        }

        $booking = Booking::findOrFail($this->bookingId);
        abort_unless($booking->status->isOpen(), 422, 'Only open bookings can be quoted.');

        $quotation = DB::transaction(function () use ($booking, $inputs, $result) {
            $quotation = Quotation::create([
                ...$inputs,
                'booking_id' => $booking->id,
                'version' => (int) Quotation::where('booking_id', $booking->id)->lockForUpdate()->max('version') + 1,
                'lines' => $result['lines'],
                'total_minor' => $result['total_minor'],
                'valid_until' => $this->validUntil ?: null,
                'terms' => $this->terms ?: null,
                'created_by' => auth()->id(),
            ]);
            if ($booking->status === BookingStatus::Enquiry) {
                $booking->forceFill(['status' => BookingStatus::Quoted])->save();
            }

            return $quotation;
        });

        session()->flash('status', "Quote v{$quotation->version} saved: ".Money::format($quotation->total_minor).'. Download the PDF or send it on WhatsApp.');
        $this->redirect(route('bookings.show', $booking));
    }

    public function render(): View
    {
        // Not under views/livewire: Livewire 4 treats files there as single-file components.
        return view('bookings._quote-builder', [
            'rateCards' => $this->rateCards(),
            'preview' => QuoteCalculator::calculate($this->inputs()),
        ]);
    }
}
