<?php

namespace App\Domain\Telemetry\Http;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Parties\Partners;
use App\Domain\Telemetry\Maps;
use App\Domain\Telemetry\Track;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/** Trip planner A to B on Google routes: options, map, breaks, halt, arrival, fuel; then a booking from it. */
class PlanController
{
    public function show(Request $request): View
    {
        $data = $request->validate([
            'from' => ['nullable', 'string', 'max:200'],
            'to' => ['nullable', 'string', 'max:200', 'required_with:from'],
            'stops' => ['nullable', 'string', 'max:2000'],
            'depart' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'vehicle' => ['nullable', 'integer'],
            'route' => ['nullable', 'integer', 'min:0', 'max:3'],
        ], ['to.required_with' => 'Where to?']);
        $stops = array_values(array_filter(array_map('trim', preg_split('/\R/', $data['stops'] ?? '') ?: [])));
        $departure = isset($data['depart']) ? CarbonImmutable::createFromFormat('Y-m-d\TH:i', $data['depart'], Track::timezone()) : CarbonImmutable::now(Track::timezone())->addHour()->startOfHour();
        $vehicles = Vehicle::whereNull('archived_at')->orderBy('registration_no')->get();
        $vehicle = isset($data['vehicle']) ? $vehicles->find($data['vehicle']) : null;

        $routes = [];
        $error = null;
        if (Maps::enabled() && filled($data['from'] ?? null)) {
            if (count($stops) > Maps::MAX_STOPS) {
                $error = 'At most '.Maps::MAX_STOPS.' places on the way.';
            } else {
                try {
                    $routes = Maps::routes($data['from'], $data['to'], $stops, $departure);
                    $error = $routes === [] ? 'Google found no driving route between these places.' : null;
                } catch (RuntimeException $e) {
                    $error = $e->getMessage();
                }
            }
        }
        $chosen = $routes[$data['route'] ?? 0] ?? $routes[0] ?? null;

        return view('gps.plan', [
            'enabled' => Maps::enabled(), 'input' => [...$data, 'stops' => implode("\n", $stops)], 'stopList' => $stops,
            'departure' => $departure, 'vehicles' => $vehicles, 'vehicle' => $vehicle, 'error' => $error,
            'routes' => $routes, 'chosen' => $chosen, 'chosenIndex' => array_search($chosen, $routes, true),
            'plan' => $chosen ? Maps::itinerary($chosen, $departure, $vehicle) : null,
            'past' => $chosen ? Maps::pastJourney($vehicle, $data['from'], $data['to']) : null,
            // Our hotels and restaurants along the road, and those in the places typed (when Google could not place them).
            'partners' => $chosen ? Partners::nearRoute($chosen['points'])->concat(Partners::inPlaces([$data['from'], $data['to'], ...$stops])->whereNull('latitude'))->unique('id')->values() : collect(),
        ]);
    }

    /** Place suggestions for the From / To / stop boxes; throttled. */
    public function places(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:3', 'max:100'], 'session' => ['required', 'string', 'max:64']]);

        return response()->json(Maps::enabled() ? Maps::suggest($data['q'], $data['session']) : []);
    }
}
