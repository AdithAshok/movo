<?php

namespace App\Domain\Bookings\Http;

use App\Domain\Bookings\Models\Booking;
use App\Domain\Bookings\Models\Quotation;
use App\Domain\Tenancy\CurrentOrganization;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class QuotationController
{
    public function pdf(Booking $booking, Quotation $quotation, CurrentOrganization $current): Response
    {
        $booking->load(['customer', 'stops']);
        $name = Str::slug($booking->number.'-quote-v'.$quotation->version).'.pdf';

        return Pdf::loadView('bookings.quote-pdf', [
            'organization' => $current->get(),
            'booking' => $booking,
            'quotation' => $quotation,
            'timezone' => $current->get()->timezone,
        ])->setPaper('a4')
            ->setOption('isFontSubsettingEnabled', true)   // embed only the glyphs used: ~40 KB instead of ~900 KB
            ->stream($name);
    }

    /** Short quote summary for WhatsApp; the PDF can be attached by hand. */
    public static function whatsappText(Booking $booking, Quotation $quotation, string $timezone): string
    {
        $from = $booking->pickup_at->copy()->timezone($timezone)->format('d M');
        $to = $booking->return_at->copy()->timezone($timezone)->format('d M Y');

        return "Quote {$booking->number} (v{$quotation->version})\n{$booking->route()}\n{$from} – {$to}\n"
            .collect($quotation->lines)->map(fn ($l) => "• {$l['label']}: ".Money::format($l['amount_minor']))->implode("\n")
            ."\nTotal: ".Money::format($quotation->total_minor)
            ."\nExtra km beyond {$quotation->included_km} km at ".Money::format($quotation->extra_km_minor).'/km. Toll, parking and permits at actuals.';
    }
}
