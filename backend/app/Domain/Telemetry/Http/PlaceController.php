<?php

namespace App\Domain\Telemetry\Http;

use App\Domain\Telemetry\Models\Place;
use App\Domain\Telemetry\Places;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Naming the places vehicles stop at, so GPS pages show "Kochi airport" instead of a map pin. */
class PlaceController
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_m' => ['nullable', 'integer', 'between:50,5000'],
            'is_base' => ['nullable', 'boolean'],
        ], ['name.required' => 'Give the place a name.']);

        $isBase = (bool) ($data['is_base'] ?? false);
        // "Mark as base" on a place that already has a name marks that place, not a second one on top of it.
        $named = $isBase ? Places::at(Place::all(), (float) $data['latitude'], (float) $data['longitude']) : null;
        $place = $named
            ? tap($named)->update(['name' => $data['name'], 'is_base' => true])
            : Place::create([...$data, 'radius_m' => $data['radius_m'] ?? 300, 'is_base' => $isBase]);

        return back()->with('status', "Saved “{$place->name}”. GPS pages now show this name.");
    }

    /** Alerts when a vehicle arrives at or leaves this place: on or off. */
    public function alerts(Place $place): RedirectResponse
    {
        $place->update(['alert_on_visit' => ! $place->alert_on_visit]);

        return back()->with('status', $place->alert_on_visit ? "Alerts on: you hear when a vehicle arrives at or leaves “{$place->name}”." : "Alerts off for “{$place->name}”.");
    }

    public function destroy(Place $place): RedirectResponse
    {
        $place->delete();

        return back()->with('status', "Removed “{$place->name}”.");
    }
}
