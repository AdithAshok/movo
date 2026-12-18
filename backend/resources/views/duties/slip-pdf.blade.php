{{-- Duty slip: the trip sheet the driver carries and the customer signs. Blank lines are filled by hand when the app is not used. --}}
@php
    use App\Domain\Identity\Phone;
    $at = fn ($value) => $value?->copy()->timezone($timezone)->format('d M Y, H:i');
    $booking = $duty->booking;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Duty slip {{ $duty->number }}</title>
    <style>
        @page { margin: 20mm 16mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10pt; color: #161B26; }
        h1 { font-size: 15pt; margin: 0; color: #0B1230; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 2.2mm 2mm; border: 0.3mm solid #C9D0DA; vertical-align: top; text-align: left; }
        th { width: 32%; background: #F1F3F6; font-weight: bold; font-size: 9pt; color: #4A5365; }
        .plain td { border: none; padding: 0; }
        .muted { color: #4A5365; font-size: 9pt; }
        .blank { height: 8mm; }
        .sign td { border: none; padding-top: 16mm; }
        .line { border-top: 0.3mm solid #161B26; padding-top: 1mm; }
    </style>
</head>
<body>
    <table class="plain">
        <tr>
            <td style="width: 60%">
                @php $logo = \App\Domain\Tenancy\Logo::dataUri($organization); @endphp
                @if ($logo)<img src="{{ $logo }}" alt="{{ $organization->name }}" style="max-height: 16mm; max-width: 55mm; margin-bottom: 2mm"><br>@endif
                <h1>{{ $organization->name }}</h1>
                <div class="muted">{{ $organization->phone ? Phone::display($organization->phone) : '' }} {{ $organization->email }}</div>
            </td>
            <td style="text-align: right">
                <div style="font-size: 13pt; font-weight: bold">DUTY SLIP</div>
                <div>{{ $duty->number }}</div>
                @if ($booking)<div class="muted">Booking {{ $booking->number }}</div>@endif
            </td>
        </tr>
    </table>

    <table style="margin-top: 6mm">
        @if ($booking)
            <tr><th>Customer</th><td>{{ $booking->customer->name }} {{ $booking->customer->phone ? '· '.Phone::display($booking->customer->phone) : '' }}</td></tr>
            <tr><th>Route</th><td>{{ $booking->route() }}</td></tr>
            <tr><th>Passengers</th><td>{{ $booking->passengers ?? '' }}</td></tr>
        @endif
        <tr><th>Vehicle</th><td>{{ $duty->vehicle->displayRegistration() }} · {{ $duty->vehicle->title() }}</td></tr>
        <tr><th>Driver</th><td>{{ $duty->driver->name }} · {{ Phone::display($duty->driver->phone) }}</td></tr>
        <tr><th>Planned</th><td>{{ $at($duty->planned_start_at) }} to {{ $at($duty->planned_end_at) }}</td></tr>
    </table>

    <table style="margin-top: 6mm">
        <tr><th></th><th style="width: 34%">Start</th><th style="width: 34%">End</th></tr>
        <tr><th>Date and time</th><td class="blank">{{ $at($duty->actual_start_at) }}</td><td class="blank">{{ $at($duty->actual_end_at) }}</td></tr>
        <tr><th>Odometer (km)</th><td class="blank">{{ $duty->startReading?->reading_km }}</td><td class="blank">{{ $duty->endReading?->reading_km }}</td></tr>
        <tr><th>Total km</th><td class="blank" colspan="2">{{ $duty->kilometres() }}</td></tr>
        <tr><th>Toll / parking / permit paid</th><td class="blank" colspan="2"></td></tr>
        <tr><th>Remarks</th><td class="blank" colspan="2">{{ $duty->notes }}</td></tr>
    </table>

    <table class="sign">
        <tr>
            <td style="width: 45%"><div class="line">Driver</div></td>
            <td style="width: 10%"></td>
            <td style="width: 45%"><div class="line">Customer{{ $duty->customer_ack_name ? ': '.$duty->customer_ack_name : '' }}</div></td>
        </tr>
    </table>
</body>
</html>
