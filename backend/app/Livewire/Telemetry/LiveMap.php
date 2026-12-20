<?php

namespace App\Livewire\Telemetry;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Operations\Enums\DutyStatus;
use App\Domain\Operations\Models\Duty;
use App\Domain\Telemetry\Gps;
use App\Domain\Telemetry\Models\Place;
use App\Domain\Telemetry\Models\VehiclePosition;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Where each tracked vehicle is now; refreshes itself while the page is open. */
class LiveMap extends Component
{
    #[Url(as: 'vehicle')]
    public ?int $selected = null;

    public function render(): View
    {
        // shortcut: polls the vendor inside the page request (throttled to once a minute); move to the queue when an organisation has many trackers.
        Gps::poll();

        $vehicles = Vehicle::with('gpsTracker')->whereNull('archived_at')
            ->whereHas('gpsTracker', fn ($q) => $q->where('is_active', true))->orderBy('registration_no')->get();
        $positions = Gps::latest($vehicles->modelKeys());
        $current = $vehicles->firstWhere('id', $this->selected) ?? $vehicles->first();

        return view('gps._live-map', [
            'vehicles' => $vehicles,
            'positions' => $positions,
            'current' => $current,
            // The running duty, for the driver's name and the Call and Share buttons.
            'duty' => $current ? Duty::with(['driver', 'booking.stops'])->where('vehicle_id', $current->id)->where('status', DutyStatus::InProgress)->first() : null,
            'fleet' => $this->fleet($vehicles, $positions, $current?->id),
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
                    'label' => $label, 'tone' => $tone, 'trail' => $trails->get($v->id, [])];
            })->values()->all(),
            'places' => Place::all(['name', 'latitude', 'longitude', 'radius_m'])
                ->map(fn (Place $p) => ['name' => $p->name, 'lat' => $p->latitude, 'lng' => $p->longitude, 'radius' => $p->radius_m])->all(),
        ];
    }
}
