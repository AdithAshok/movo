<?php

namespace App\Domain\Telemetry\Http;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Telemetry\Gps;
use App\Domain\Telemetry\Models\GpsTracker;
use App\Domain\Tenancy\CurrentOrganization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Settings → GPS tracking: which vendor and login each vehicle's tracker uses. */
class GpsSettingsController
{
    public function index(): View
    {
        $vehicles = Vehicle::with('gpsTracker')->whereNull('archived_at')->orderBy('registration_no')->get();

        return view('gps.settings', ['vehicles' => $vehicles, 'positions' => Gps::latest($vehicles->modelKeys())]);
    }

    /** The speed above which the GPS report counts over-speeding. */
    public function limits(Request $request): RedirectResponse
    {
        $data = $request->validate(['speed_limit_kmh' => ['required', 'integer', 'between:20,200']]);
        $organization = app(CurrentOrganization::class)->get();
        $organization->update(['settings' => [...($organization->settings ?? []), 'gps_speed_limit_kmh' => (int) $data['speed_limit_kmh']]]);

        return to_route('gps.settings')->with('status', "Over-speed is now anything above {$data['speed_limit_kmh']} km/h.");
    }

    public function edit(Vehicle $vehicle): View
    {
        return view('gps.tracker', ['vehicle' => $vehicle, 'tracker' => $vehicle->gpsTracker]);
    }

    public function update(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $data = $request->validate([
            'provider' => ['required', Rule::in(array_keys(config('gps.providers')))],
            'credential' => ['required', 'string', 'max:200'],
            'is_active' => ['boolean'],
        ], ['credential.required' => 'Enter the login the GPS company gave for this vehicle.']);

        $tracker = GpsTracker::updateOrCreate(['vehicle_id' => $vehicle->id], [
            'provider' => $data['provider'], 'credential' => trim($data['credential']), 'is_active' => $request->boolean('is_active'),
        ]);
        $tracker->setRelation('vehicle', $vehicle);

        $name = $vehicle->displayRegistration();
        if (! $tracker->is_active) {
            return to_route('gps.settings')->with('status', "GPS tracking for {$name} is off.");
        }
        Gps::pollOne($tracker);
        $tracker->refresh();
        $last = Gps::latest([$vehicle->id])->get($vehicle->id);

        return to_route('gps.settings')->with('status', match (true) {
            $tracker->last_error !== null => "Saved, but MOVO could not get a position for {$name}: {$tracker->last_error}",
            $last !== null => "Connected. {$name}'s last position is from ".$last->fixed_at->timezone(app(CurrentOrganization::class)->get()->timezone ?? config('app.timezone'))->format('d M, g:i a').'.',
            default => "Saved. The GPS company allows one check a minute, so {$name}'s position appears within a couple of minutes.",
        });
    }

    public function destroy(Vehicle $vehicle): RedirectResponse
    {
        $vehicle->gpsTracker?->delete();

        return to_route('gps.settings')->with('status', "GPS tracker removed from {$vehicle->displayRegistration()}. Its past positions are kept.");
    }
}
