{{-- Printed invoice (dompdf: simple tables and inline styles only; DejaVu Sans has the ₹ sign). --}}
@php use App\Support\Money; use App\Domain\Identity\Phone; $customer = $invoice->customer; $booking = $invoice->booking; @endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $invoice->number }}</title>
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
        .cancelled { color: #C2302B; font-size: 14pt; font-weight: bold; }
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
                <div style="font-size: 14pt; font-weight: bold">INVOICE</div>
                <div>{{ $invoice->number }}</div>
                <div class="muted small">Date {{ $invoice->invoice_date->format('d M Y') }}</div>
                @if ($invoice->due_date)<div class="muted small">Due by {{ $invoice->due_date->format('d M Y') }}</div>@endif
                @if ($invoice->isCancelled())<div class="cancelled">CANCELLED</div>@endif
            </td>
        </tr>
    </table>

    <table style="margin-top: 8mm">
        <tr>
            <td style="width: 50%; vertical-align: top" class="box">
                <div class="muted small">Bill to</div>
                <strong>{{ $customer->name }}</strong>
                @if ($customer->contact_person)<div>{{ $customer->contact_person }}</div>@endif
                @if ($customer->address)<div class="small" style="white-space: pre-line">{{ $customer->address }}</div>@endif
                @if ($customer->phone)<div class="small">{{ Phone::display($customer->phone) }}</div>@endif
                @if ($customer->gstin)<div class="small">GSTIN {{ $customer->gstin }}</div>@endif
            </td>
            <td style="width: 50%; vertical-align: top" class="box">
                @if ($booking)
                    <div class="muted small">Trip · {{ $booking->number }}</div>
                    <div>{{ $booking->route() }}</div>
                    <div class="small">{{ $booking->pickup_at->copy()->timezone($timezone)->format('d M Y') }} to {{ $booking->return_at->copy()->timezone($timezone)->format('d M Y') }}</div>
                @endif
            </td>
        </tr>
    </table>

    <table class="lines" style="margin-top: 8mm">
        <thead><tr><th>Description</th><th class="num">Amount</th></tr></thead>
        <tbody>
            @foreach ($invoice->lines as $line)
                <tr>
                    <td>{{ $line->label }}@if ($line->detail)<div class="muted small">{{ $line->detail }}</div>@endif</td>
                    <td class="num">{{ Money::format($line->amount_minor) }}</td>
                </tr>
            @endforeach
            <tr class="total"><td>Total</td><td class="num">{{ Money::format($invoice->total_minor) }}</td></tr>
        </tbody>
    </table>
    @unless ($organization->gst_registered)<p class="muted small">GST not applicable.</p>@endunless
    @if ($invoice->notes)<div style="margin-top: 6mm; white-space: pre-line" class="small">{{ $invoice->notes }}</div>@endif
</body>
</html>
