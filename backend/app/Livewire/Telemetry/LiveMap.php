<?php

namespace App\Livewire\Telemetry;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Operations\Enums\DutyStatus;
use App\Domain\Operations\Models\Duty;
use App\Domain\Telemetry\Gps;
use App\Domain\Telemetry\Maps;
use App\Domain\Telemetry\Models\Place;
use App\Domain\Telemetry\Models\VehiclePosition;
use App\Domain\Telemetry\PhoneTracking;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Where each tracked vehicle is now; refreshes itself while the page is open. */
class LiveMap extends Component
{
    #[Url(as: 'vehicle')]
    public ?int $selected = null;

    /** Phone filter buttons: which states each one shows. */
    public const FILTERS = ['moving' => ['moving'], 'parked' => ['parked', 'idle'], 'no-signal' => ['stale', 'none']];

    public string $show = 'all';

    public string $search = '';

    public function render(): View
    {
        // shortcut: polls the vendor inside the page request (throttled to once a minute); move to the queue when an organisation has many trackers.
        Gps::poll();

        // Vehicles with a tracker, and any whose driver's phone is sharing right now (a vehicle needs no tracker for that).
        $phones = PhoneTracking::latest(Vehicle::whereNull('archived_at')->pluck('id')->all());
        $vehicles = Vehicle::with('gpsTracker')->whereNull('archived_at')
            ->where(fn ($q) => $q->whereHas('gpsTracker', fn ($t) => $t->where('is_active', true))->orWhereIn('id', $phones->keys()))
            ->orderBy('registration_no')->get();
        $trackers = Gps::latest($vehicles->modelKeys());
        // Where each vehicle is: the phone's fix when it is newer than the tracker's (it comes every few seconds).
        $positions = $vehicles->mapWithKeys(function (Vehicle $v) use ($trackers, $phones) {
            $tracker = $trackers->get($v->id);
            $phone = $phones->get($v->id);
            $best = $phone && (! $tracker || $phone->fixed_at->gt($tracker->fixed_at))
                ? new VehiclePosition(['vehicle_id' => $v->id, 'fixed_at' => $phone->fixed_at, 'latitude' => $phone->latitude, 'longitude' => $phone->longitude,
                    'speed_kmh' => $phone->speed_kmh ?? 0, 'heading' => $phone->heading, 'ignition' => $tracker?->ignition])
                : $tracker;

            return $best ? [$v->id => $best] : [];
        });
        // Running duties: the driver's name, and the Call and Share buttons.
        $duties = Duty::with(['driver', 'booking.stops'])->whereIn('vehicle_id', $vehicles->modelKeys())
            ->where('status', DutyStatus::InProgress)->get()->keyBy('vehicle_id');
        $states = $vehicles->mapWithKeys(fn (Vehicle $v) => [$v->id => Gps::state($positions->get($v->id))]);
        $counts = collect(self::FILTERS)->map(fn (array $keep) => $states->filter(fn ($s) => in_array($s, $keep, true))->count());

        $needle = mb_strtolower(str_replace(' ', '', $this->search));
        $shown = $vehicles->filter(fn (Vehicle $v) => ($this->show === 'all' || in_array($states[$v->id], self::FILTERS[$this->show] ?? [], true))
            && ($needle === '' || str_contains(mb_strtolower($v->registration_no.str_replace(' ', '', (string) $duties->get($v->id)?->driver->name)), $needle)))->values();
        $current = $shown->firstWhere('id', $this->selected) ?? $shown->first();

        return view('gps._live-map', [
            'vehicles' => $vehicles,
            'shown' => $shown,
            'counts' => $counts,
            'positions' => $positions,
            'trackers' => $trackers,
            'phones' => $phones,
            'current' => $current,
            'duties' => $duties,
            'duty' => $current ? $duties->get($current->id) : null,
            'where' => ($at = $current ? $positions->get($current->id) : null) ? Maps::placeName($at->latitude, $at->longitude) : null,
            'fleet' => $this->fleet($shown, $positions, $current?->id),
        ]);
    }

    /**
     * What the map draws: each vehicle's dot (coloured by state) and its last two hours, and the named places.
     *
     * @param  Collection<int, Vehicle>  $vehicles
     * @param  Collection<int, VehiclePosition>  $positions
     * @return array<string, mixed>
     */
    private function fleet(Collection $vehicles, Collection $positions, ?int $selected): array
    {
        $trails = VehiclePosition::whereIn('vehicle_id', $positions->keys())->where('fixed_at', '>=', now()->subHours(2))
            ->orderBy('fixed_at')->toBase()->get(['vehicle_id', 'latitude', 'longitude'])
            ->groupBy('vehicle_id')->map(fn ($rows) => $rows->map(fn ($r) => [(float) $r->latitude, (float) $r->longitude])->values()->all());

        return [
            'selected' => $selected,
            'vehicles' => $vehicles->filter(fn (Vehicle $v) => $positions->has($v->id))->map(function (Vehicle $v) use ($positions, $trails) {
                $position = $positions[$v->id];
                [$label, $tone] = Gps::STATES[Gps::state($position)];

                return ['id' => $v->id, 'reg' => $v->displayRegistration(), 'lat' => $position->latitude, 'lng' => $position->longitude,
                    'label' => Gps::state($position) === 'moving' ? $position->speed_kmh.' km/h' : $label, 'tone' => $tone, 'trail' => $trails->get($v->id, []), 't' => $position->fixed_at->timestamp];
            })->values()->all(),
            'places' => Place::all(['name', 'latitude', 'longitude', 'radius_m'])
                ->map(fn (Place $p) => ['name' => $p->name, 'lat' => $p->latitude, 'lng' => $p->longitude, 'radius' => $p->radius_m])->all(),
        ];
    }
}
