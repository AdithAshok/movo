<?php

namespace App\Domain\Telemetry\Http;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Telemetry\Analytics;
use App\Domain\Telemetry\Models\GpsDay;
use App\Domain\Telemetry\Models\Place;
use App\Domain\Telemetry\Places;
use App\Domain\Telemetry\Track;
use App\Domain\Tenancy\CurrentOrganization;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Where a vehicle went on a day, and GPS totals per vehicle per day for a period. */
class GpsHistoryController
{
    public const MAX_DAYS = 62;

    public function __construct(private CurrentOrganization $current) {}

    public function show(Request $request, Vehicle $vehicle): View|RedirectResponse
    {
        $request->validate(['date' => ['nullable', 'date_format:Y-m-d'], 'vehicle' => ['nullable', 'integer']]);
        $today = $this->current->today()->toDateString();
        $date = min($request->query('date', $today), $today);
        if ($request->filled('vehicle') && $request->integer('vehicle') !== $vehicle->id) {   // the vehicle picker
            return to_route('gps.history', [Vehicle::findOrFail($request->integer('vehicle')), 'date' => $date]);
        }

        return view('gps.history', [
            'vehicle' => $vehicle,
            'vehicles' => Vehicle::whereHas('gpsTracker')->whereNull('archived_at')->orderBy('registration_no')->get(),
            'date' => CarbonImmutable::parse($date),
            'isToday' => $date === $today,
            'track' => Track::day($vehicle->id, $date),
            'places' => Place::all(),
        ]);
    }

    /** The day's positions as a spreadsheet: time, place, speed, ignition and km so far. */
    public function csv(Request $request, Vehicle $vehicle): StreamedResponse
    {
        $date = $request->validate(['date' => ['required', 'date_format:Y-m-d']])['date'];
        $fixes = Track::day($vehicle->id, $date)['playback'];
        $places = Place::all();
        $timezone = Track::timezone();

        return response()->streamDownload(function () use ($fixes, $places, $timezone) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");   // BOM so Excel reads place names correctly
            fputcsv($out, ['Time', 'Latitude', 'Longitude', 'Speed (km/h)', 'Ignition', 'Place', 'Km so far']);
            $km = 0.0;
            foreach ($fixes as $i => [$t, $lat, $lng, $speed, $ignition]) {
                if ($i > 0) {
                    $km += Places::metres($fixes[$i - 1][1], $fixes[$i - 1][2], $lat, $lng) / 1000;
                }
                $place = Places::at($places, $lat, $lng)->name ?? '';
                fputcsv($out, [CarbonImmutable::createFromTimestamp($t, $timezone)->format('Y-m-d H:i'), $lat, $lng, $speed,
                    $ignition === null ? '' : ($ignition ? 'On' : 'Off'), preg_match('/^[=+\-@]/', $place) ? "'".$place : $place, round($km, 2)]);
            }
            fclose($out);
        }, Str::slug($vehicle->registration_no)."-route-{$date}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Places, patterns, use, idling, fuel and driver behaviour of one vehicle over a period. */
    public function analytics(Request $request): View
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'vehicle' => ['nullable', 'integer'],
        ]);
        $today = $this->current->today();
        $to = CarbonImmutable::parse(min($data['to'] ?? $today->toDateString(), $today->toDateString()), Track::timezone());
        $from = CarbonImmutable::parse($data['from'] ?? $to->subDays(29)->toDateString(), Track::timezone())->max($to->subDays(self::MAX_DAYS - 1));
        $vehicles = Vehicle::whereHas('gpsTracker')->orderBy('registration_no')->get();
        $vehicle = isset($data['vehicle']) ? $vehicles->find($data['vehicle']) ?? abort(404) : $vehicles->first();

        return view('gps.analytics', [
            'vehicle' => $vehicle, 'vehicles' => $vehicles, 'from' => $from, 'to' => $to,
            'clamped' => isset($data['from']) && $from->toDateString() !== $data['from'],
            'a' => $vehicle ? Analytics::period($vehicle, $from, $to) : null,
            'places' => Place::orderBy('name')->get(),
        ]);
    }

    public function report(Request $request): View
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'vehicle' => ['nullable', 'integer'],
        ]);
        $today = $this->current->today();
        $to = CarbonImmutable::parse(min($data['to'] ?? $today->toDateString(), $today->toDateString()));
        $from = CarbonImmutable::parse($data['from'] ?? $to->subDays(6)->toDateString())->max($to->subDays(self::MAX_DAYS - 1));
        $vehicles = Vehicle::whereHas('gpsTracker')->when($data['vehicle'] ?? null, fn ($q, $id) => $q->whereKey($id))->orderBy('registration_no')->get();

        $places = Place::all();
        $report = $vehicles->map(function (Vehicle $vehicle) use ($from, $to, $places) {
            // Days whose positions were deleted keep their saved totals.
            $saved = GpsDay::where('vehicle_id', $vehicle->id)->whereBetween('date', [$from->toDateString(), $to->toDateString()])->get()
                ->keyBy(fn (GpsDay $day) => $day->date->toDateString());
            $days = $stoppedAt = [];
            for ($day = $from; $day->lte($to); $day = $day->addDay()) {
                $date = $day->toDateString();
                if (($totals = $saved->get($date)?->totals) !== null) {
                    $days[$date] = $totals;   // its positions are gone, so its stops are too

                    continue;
                }
                $track = Track::day($vehicle->id, $date);
                $days[$date] = $track['totals'];
                foreach ($track['stops'] as $stop) {
                    if ($stop['minutes'] >= Analytics::PLACE_STOP_MINUTES && ($named = Places::at($places, $stop['place']['lat'], $stop['place']['lng']))) {
                        $stoppedAt[$date][$named->id] = $named->name;
                    }
                }
            }

            return ['vehicle' => $vehicle, 'days' => $days, 'total' => Track::sum($days), 'stopped_at' => $stoppedAt];
        });

        return view('gps.report', [
            'report' => $report,
            'vehicles' => Vehicle::whereHas('gpsTracker')->orderBy('registration_no')->get(),
            'from' => $from, 'to' => $to, 'vehicleId' => $data['vehicle'] ?? null,
            'clamped' => isset($data['from']) && $from->toDateString() !== $data['from'],
        ]);
    }
}
