{{-- Printed quote (dompdf: simple tables and inline styles only; DejaVu Sans has the ₹ sign). --}}
@php use App\Support\Money; use App\Domain\Identity\Phone; @endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Quote {{ $booking->number }} v{{ $quotation->version }}</title>
    <style>
        @page { margin: 28mm 18mm 22mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10pt; color: #161B26; }
        h1 { font-size: 16pt; margin: 0 0 2mm; color: #0B1230; }
        .muted { color: #4A5365; }
        table { width: 100%; border-collapse: collapse; }
        .lines td, .lines th { padding: 2mm 1.5mm; border-bottom: 0.3mm solid #E1E5EB; vertical-align: top; }
        .lines th { text-align: left; font-weight: bold; color: #4A5365; font-size: 9pt; }
        .num, .lines th.num { text-align: right; white-space: nowrap; }
        .total td { font-weight: bold; font-size: 12pt; border-bottom: none; border-top: 0.6mm solid #0B1230; }
        .box { border: 0.3mm solid #E1E5EB; padding: 3mm; }
        .small { font-size: 8.5pt; }
    </style>
</head>
<body>
    <table>
        <tr>
            <td style="width: 60%">
                @php $logo = \App\Domain\Tenancy\Logo::dataUri($organization); @endphp
                @if ($logo)<img src="{{ $logo }}" alt="{{ $organization->name }}" style="max-height: 16mm; max-width: 55mm; margin-bottom: 2mm"><br>@endif
                <h1>{{ $organization->name }}</h1>
                @if ($organization->legal_name)<div class="muted">{{ $organization->legal_name }}</div>@endif
                @if ($organization->address)<div class="muted small" style="white-space: pre-line">{{ $organization->address }}</div>@endif
                <div class="muted small">
                    {{ $organization->phone ? Phone::display($organization->phone) : '' }}{{ $organization->phone && $organization->email ? ' · ' : '' }}{{ $organization->email }}
                </div>
                @if ($organization->gstin)<div class="muted small">GSTIN {{ $organization->gstin }}</div>@endif
            </td>
            <td style="width: 40%; text-align: right; vertical-align: top">
                <div style="font-size: 14pt; font-weight: bold">QUOTATION</div>
                <div>{{ $booking->number }} · v{{ $quotation->version }}</div>
                <div class="muted small">Date {{ $quotation->created_at->timezone($timezone)->format('d M Y') }}</div>
                @if ($quotation->valid_until)<div class="muted small">Valid until {{ $quotation->valid_until->format('d M Y') }}</div>@endif
            </td>
        </tr>
    </table>

    <table style="margin-top: 8mm">
        <tr>
            <td style="width: 50%; vertical-align: top" class="box">
                <div class="muted small">For</div>
                <strong>{{ $booking->customer->name }}</strong>
                @if ($booking->customer->contact_person)<div>{{ $booking->customer->contact_person }}</div>@endif
                @if ($booking->customer->phone)<div class="small">{{ Phone::display($booking->customer->phone) }}</div>@endif
            </td>
            <td style="width: 50%; vertical-align: top" class="box">
                <div class="muted small">Trip</div>
                <div>{{ $booking->route() }}</div>
                <div class="small">{{ $booking->pickup_at->copy()->timezone($timezone)->format('d M Y, H:i') }} to {{ $booking->return_at->copy()->timezone($timezone)->format('d M Y, H:i') }}</div>
                @if ($booking->passengers)<div class="small">{{ $booking->passengers }} passengers</div>@endif
            </td>
        </tr>
    </table>

    <table class="lines" style="margin-top: 8mm">
        <thead><tr><th>Description</th><th class="num">Amount</th></tr></thead>
        <tbody>
            @foreach ($quotation->lines as $line)
                <tr>
                    <td>{{ $line['label'] }}@if ($line['detail'])<div class="muted small">{{ $line['detail'] }}</div>@endif</td>
                    <td class="num">{{ Money::format($line['amount_minor']) }}</td>
                </tr>
            @endforeach
            <tr class="total"><td>Total</td><td class="num">{{ Money::format($quotation->total_minor) }}</td></tr>
        </tbody>
    </table>
    @unless ($organization->gst_registered)<p class="muted small">GST not applicable.</p>@endunless

    <div style="margin-top: 6mm" class="small">
        <strong>Extra kilometres:</strong> beyond {{ $quotation->basis === 'day' ? $quotation->included_km * max(1, $quotation->days) : $quotation->included_km }} km, at {{ Money::format($quotation->extra_km_minor) }} per km.
    </div>
    @if ($quotation->terms)
        <div style="margin-top: 4mm" class="small"><strong>Terms</strong><div style="white-space: pre-line">{{ $quotation->terms }}</div></div>
    @endif
</body>
</html>
