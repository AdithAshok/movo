<?php

namespace App\Domain\Telemetry;

use App\Domain\Bookings\Models\Booking;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Operations\Enums\DutyStatus;
use App\Domain\Operations\Models\Duty;
use App\Domain\Telemetry\Models\Place;
use App\Domain\Telemetry\Models\VehiclePosition;
use App\Domain\Tenancy\CurrentOrganization;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Google Maps Platform, from the server only (the key never reaches the browser): place suggestions
 * (Places API New, Autocomplete) and routes (Routes API computeRoutes), plus the trip plan built on a
 * route: breaks, overnight halt, arrival, fuel and fuel stops. Results are cached to stay in the free caps.
 *
 * @phpstan-type Route array{km: float, minutes: int, summary: string, toll_minor: int|null, points: list<array{0: float, 1: float}>}
 */
final class Maps
{
    public const MAX_STOPS = 8;

    public static function enabled(): bool
    {
        return filled(config('services.google_maps.key'));
    }

    /**
     * Place names for what was typed, in India. One session token per search box keeps it billed as one session.
     *
     * @return list<string>
     */
    public static function suggest(string $input, string $sessionToken): array
    {
        $response = Http::timeout(8)->withHeaders(['X-Goog-Api-Key' => (string) config('services.google_maps.key')])
            ->post('https://places.googleapis.com/v1/places:autocomplete', [
                'input' => $input, 'sessionToken' => $sessionToken, 'includedRegionCodes' => ['in'], 'languageCode' => 'en-IN',
            ]);
        if ($response->failed()) {
            return [];
        }

        return array_values(array_filter(array_map(fn ($s) => $s['placePrediction']['text']['text'] ?? null, (array) $response->json('suggestions', []))));
    }

    /**
     * Where a point is, in words: "At <named place>" when it is inside one of the organisation's places, else
     * "Near <road>, <area>, <taluk>" from Google Geocoding. Cached for 30 days per ~110 m square (3 decimals),
     * so a parked vehicle costs one lookup and a moving one about one a minute (a fix a minute) while watched.
     * Null when unknown (no key, Geocoding API off).
     */
    public static function placeName(float $lat, float $lng): ?string
    {
        if ($place = Places::at(Place::all(), $lat, $lng)) {
            return 'At '.$place->name;
        }
        if (! self::enabled()) {
            return null;
        }
        $key = 'maps:road:'.round($lat, 3).','.round($lng, 3);
        $name = Cache::get($key);
        if ($name === null) {
            $response = rescue(fn () => Http::timeout(4)->get('https://maps.googleapis.com/maps/api/geocode/json', [
                'latlng' => "{$lat},{$lng}", 'key' => (string) config('services.google_maps.key'), 'language' => 'en',
            ]), null, false);
            $status = $response?->json('status');
            $parts = collect((array) $response?->json('results', []))->flatMap(fn ($r) => (array) ($r['address_components'] ?? []));
            $pick = fn (array $types) => $parts->first(fn ($c) => array_intersect($types, (array) ($c['types'] ?? [])) !== [])['long_name'] ?? null;
            // Results come most exact first: the road, then the area, the village and the taluk ("Malliyoor Temple Road, Manjoor, Vaikam").
            $name = implode(', ', array_unique(array_filter([
                $pick(['route']),
                $pick(['neighborhood', 'sublocality_level_2', 'sublocality_level_1', 'sublocality']),
                $pick(['locality']),
                $pick(['administrative_area_level_4', 'administrative_area_level_3', 'administrative_area_level_2']),
            ])));
            // A refusal (API off, quota) is asked again in 10 minutes, not on every refresh of the map.
            Cache::put($key, $name, in_array($status, ['OK', 'ZERO_RESULTS'], true) ? now()->addDays(30) : now()->addMinutes(10));
        }

        return $name === '' ? null : 'Near '.$name;
    }

    /**
     * Where an address is, from Google Geocoding (India). Cached 30 days; null when not found or no key.
     *
     * @return array{lat: float, lng: float}|null
     */
    public static function geocode(string $address): ?array
    {
        if (! self::enabled() || trim($address) === '') {
            return null;
        }

        return Cache::remember('maps:geo:'.md5(mb_strtolower(trim($address))), now()->addDays(30), function () use ($address) {
            $response = rescue(fn () => Http::timeout(6)->get('https://maps.googleapis.com/maps/api/geocode/json', [
                'address' => $address, 'region' => 'in', 'components' => 'country:IN', 'key' => (string) config('services.google_maps.key'),
            ]), null, false);
            $location = $response?->json('results.0.geometry.location');

            return is_array($location) ? ['lat' => (float) $location['lat'], 'lng' => (float) $location['lng']] : null;
        });
    }

    /**
     * Driving routes from $from to $to through $stops (place names, or [lat, lng] for a vehicle's position).
     * Alternatives come only without stops (a Routes API rule). Cached by the places and the departure hour.
     *
     * @param  string|array{0: float, 1: float}  $from
     * @param  list<string>  $stops
     * @return list<Route>
     */
    public static function routes(string|array $from, string $to, array $stops, CarbonImmutable $departure): array
    {
        $body = [
            'origin' => self::waypoint($from), 'destination' => self::waypoint($to),
            'intermediates' => array_map(self::waypoint(...), array_slice($stops, 0, self::MAX_STOPS)),
            'travelMode' => 'DRIVE', 'routingPreference' => 'TRAFFIC_AWARE', 'computeAlternativeRoutes' => $stops === [],
            'extraComputations' => ['TOLLS'], 'languageCode' => 'en-IN', 'regionCode' => 'IN', 'units' => 'METRIC',
        ];
        if ($departure->isFuture()) {
            $body['departureTime'] = $departure->utc()->format('Y-m-d\TH:i:s\Z');
        }

        return Cache::remember('maps:routes:'.md5(json_encode([$body, $departure->utc()->format('Y-m-d H')]) ?: ''), now()->addHours(6), function () use ($body) {
            $response = Http::timeout(15)->withHeaders([
                'X-Goog-Api-Key' => (string) config('services.google_maps.key'),
                'X-Goog-FieldMask' => 'routes.distanceMeters,routes.duration,routes.description,routes.polyline.encodedPolyline,routes.travelAdvisory.tollInfo',
            ])->post('https://routes.googleapis.com/directions/v2:computeRoutes', $body);
            if ($response->failed()) {
                throw new RuntimeException('Google could not plan this route: '.($response->json('error.message') ?? 'error '.$response->status()).'.');
            }

            return array_map(fn (array $r) => [
                'km' => round(($r['distanceMeters'] ?? 0) / 1000, 1),
                'minutes' => (int) round((int) rtrim((string) ($r['duration'] ?? '0s'), 's') / 60),
                'summary' => (string) ($r['description'] ?? ''),
                'toll_minor' => self::tollMinor($r['travelAdvisory']['tollInfo']['estimatedPrice'] ?? null),
                'points' => self::decode((string) ($r['polyline']['encodedPolyline'] ?? '')),
            ], (array) $response->json('routes', []));
        });
    }

    /**
     * The trip on a route: a break every 2½ hours of driving, a night's halt after 10 hours, fuel stops when
     * the distance passes 80% of a full tank, and the arrival time. All times are estimates.
     *
     * @param  Route  $route
     * @return array<string, mixed>
     */
    public static function itinerary(array $route, CarbonImmutable $departure, ?Vehicle $vehicle): array
    {
        $breakEvery = Insights::LONG_STRETCH_MINUTES;
        $dayLimit = (int) config('gps.plan.drive_hours_a_day') * 60;
        $along = self::cumulative($route['points']);
        $stops = [];
        $pause = 0;   // minutes of breaks and halts so far
        for ($drive = $breakEvery; $drive < $route['minutes']; $drive += $breakEvery) {
            $halt = intdiv($drive, $dayLimit) > intdiv($drive - $breakEvery, $dayLimit);
            $stops[] = ['kind' => $halt ? 'halt' : 'break', 'at' => $departure->addMinutes($drive + $pause), 'drive' => $drive,
                'point' => self::pointAt($route['points'], $along, $drive / $route['minutes'])];
            $pause += $halt ? (int) config('gps.plan.halt_hours') * 60 : Analytics::BREAK_MINUTES;
        }

        $measured = $vehicle ? Analytics::kmPerLitre($vehicle) : null;
        $kmpl = $measured ?? (float) config('gps.plan.default_kmpl');
        $litres = $route['km'] / $kmpl;
        $price = Analytics::fuelPrice(app(CurrentOrganization::class)->today());
        $fuelStops = [];
        if ($vehicle?->tank_litres) {
            $leg = 0.8 * $vehicle->tank_litres * $kmpl;   // km on 80% of a full tank
            for ($km = $leg; $km < $route['km']; $km += $leg) {
                $fuelStops[] = ['km' => (int) round($km), 'point' => self::pointAt($route['points'], $along, $km / $route['km'])];
            }
        }

        return [
            'stops' => $stops,
            'arrival' => $departure->addMinutes($route['minutes'] + $pause),
            'fuel' => ['kmpl' => round($kmpl, 1), 'measured' => $measured !== null,
                'litres' => round($litres, 1), 'cost_minor' => $price === null ? null : (int) round($litres * $price)],
            'fuel_stops' => $fuelStops,
        ];
    }

    /** "Your past trips on this journey took…": the usual time between two named places, from the vehicle's GPS. */
    public static function pastJourney(?Vehicle $vehicle, string $from, string $to): ?int
    {
        $places = Place::all();
        $a = $places->first(fn (Place $p) => strcasecmp($p->name, trim($from)) === 0);
        $b = $places->first(fn (Place $p) => strcasecmp($p->name, trim($to)) === 0);
        if (! $vehicle || ! $a || ! $b) {
            return null;
        }
        $today = app(CurrentOrganization::class)->today();
        foreach (Analytics::period($vehicle, $today->subDays(61), $today)['patterns']['journeys'] as $journey) {
            if ($journey['name'] === "{$a->name} → {$b->name}") {
                return $journey['usual_minutes'];
            }
        }

        return null;
    }

    /**
     * Km left and arrival for a duty in progress, from the vehicle's latest position through the booking's stops
     * it has not reached yet to the drop. At most every 5 minutes.
     *
     * @return array{km: float, minutes: int, at: CarbonImmutable, via: list<string>}|null
     */
    public static function eta(Duty $duty): ?array
    {
        $to = $duty->booking->drop_location ?? $duty->booking?->pickup_location;
        if (! self::enabled() || $duty->status !== DutyStatus::InProgress || blank($to)) {
            return null;
        }

        // false, not null, when there is no answer: Cache::remember does not keep null, and every page refresh would call Google again.
        // Plain values only: the shared cache does not unserialize objects (cache.serializable_classes = false).
        $eta = Cache::remember("maps:eta:v2:{$duty->organization_id}:{$duty->id}", now()->addMinutes(5), function () use ($duty, $to) {
            $position = Gps::latest([$duty->vehicle_id])->first();
            if (! $position) {
                return false;
            }
            $via = self::stopsLeft($duty);
            try {
                $route = self::routes([$position->latitude, $position->longitude], (string) $to, $via, CarbonImmutable::now())[0] ?? null;
            } catch (RuntimeException) {
                return false;
            }

            return $route ? ['km' => $route['km'], 'minutes' => $route['minutes'], 'at' => CarbonImmutable::now()->addMinutes($route['minutes'])->getTimestamp(), 'via' => $via] : false;
        });

        return $eta ? [...$eta, 'at' => CarbonImmutable::createFromTimestamp($eta['at'], 'UTC')] : null;
    }

    /**
     * The booking's stops after the last one the vehicle has been within about 3 km of since the duty started.
     * A stop Google cannot place counts as not reached.
     *
     * @return list<string>
     */
    private static function stopsLeft(Duty $duty): array
    {
        $stops = $duty->booking?->stops()->pluck('place')->all() ?? [];
        $reached = -1;
        foreach ($stops as $i => $place) {
            $at = self::geocode($place);
            if ($at && VehiclePosition::where('vehicle_id', $duty->vehicle_id)->where('fixed_at', '>=', $duty->actual_start_at)
                ->whereBetween('latitude', [$at['lat'] - 0.03, $at['lat'] + 0.03])
                ->whereBetween('longitude', [$at['lng'] - 0.03, $at['lng'] + 0.03])->exists()) {
                $reached = $i;
            }
        }

        return array_values(array_slice($stops, $reached + 1));
    }

    /**
     * The tracked vehicles by driving time from where each is now to the booking's pickup, and whether each is free
     * for the trip's dates. One Routes call per vehicle (cached for the hour), so it runs only when asked.
     *
     * @return list<array{vehicle: Vehicle, km: float|null, minutes: int|null, seen: CarbonInterface, clash: Duty|null}>
     */
    public static function nearest(Booking $booking): array
    {
        $vehicles = Vehicle::whereNull('archived_at')->where('lifecycle_status', 'active')
            ->whereHas('gpsTracker', fn ($q) => $q->where('is_active', true))->get();
        $positions = Gps::latest($vehicles->modelKeys());

        $rows = $vehicles->filter(fn (Vehicle $v) => $positions->has($v->id))->map(function (Vehicle $v) use ($booking, $positions) {
            $position = $positions[$v->id];
            try {
                $route = self::routes([$position->latitude, $position->longitude], (string) $booking->pickup_location, [], CarbonImmutable::now())[0] ?? null;
            } catch (RuntimeException) {
                $route = null;
            }

            return ['vehicle' => $v, 'km' => $route['km'] ?? null, 'minutes' => $route['minutes'] ?? null, 'seen' => $position->fixed_at,
                'clash' => Duty::overlapping('vehicle_id', $v->id, $booking->pickup_at, $booking->return_at)];
        });

        return $rows->sortBy(fn ($r) => [$r['clash'] ? 1 : 0, $r['minutes'] ?? PHP_INT_MAX])->values()->all();
    }

    /**
     * Google's encoded polyline format to [lat, lng] points.
     *
     * @return list<array{0: float, 1: float}>
     */
    public static function decode(string $encoded): array
    {
        $points = [];
        [$index, $lat, $lng, $length] = [0, 0, 0, strlen($encoded)];
        while ($index < $length) {
            foreach ([0, 1] as $axis) {
                [$result, $shift] = [0, 0];
                do {
                    $byte = ord($encoded[$index++]) - 63;
                    $result |= ($byte & 0x1F) << $shift;
                    $shift += 5;
                } while ($byte >= 0x20 && $index < $length);
                $delta = ($result & 1) ? ~($result >> 1) : ($result >> 1);
                $axis === 0 ? $lat += $delta : $lng += $delta;
            }
            $points[] = [round($lat / 1e5, 5), round($lng / 1e5, 5)];
        }

        return $points;
    }

    /**
     * @param  string|array{0: float, 1: float}  $place
     * @return array<string, mixed>
     */
    private static function waypoint(string|array $place): array
    {
        return is_string($place) ? ['address' => $place] : ['location' => ['latLng' => ['latitude' => $place[0], 'longitude' => $place[1]]]];
    }

    /** @param  mixed  $price  Routes API Money: {currencyCode, units, nanos}, or a list of them */
    private static function tollMinor(mixed $price): ?int
    {
        $inr = collect(is_array($price) ? $price : [])->firstWhere('currencyCode', 'INR');

        return $inr === null ? null : (int) $inr['units'] * 100 + intdiv((int) ($inr['nanos'] ?? 0), 10_000_000);
    }

    /**
     * Km from the start to each point.
     *
     * @param  list<array{0: float, 1: float}>  $points
     * @return list<float>
     */
    private static function cumulative(array $points): array
    {
        $along = [];
        $total = 0.0;
        foreach ($points as $i => $p) {
            $total += $i > 0 ? Places::metres($points[$i - 1][0], $points[$i - 1][1], $p[0], $p[1]) / 1000 : 0;
            $along[] = $total;
        }

        return $along;
    }

    /**
     * The point a fraction of the way along the line.
     *
     * @param  list<array{0: float, 1: float}>  $points
     * @param  list<float>  $along
     * @return array{lat: float, lng: float}|null
     */
    private static function pointAt(array $points, array $along, float $fraction): ?array
    {
        if ($points === []) {
            return null;
        }
        $target = end($along) * min(1, max(0, $fraction));
        foreach ($along as $i => $km) {
            if ($km >= $target) {
                return ['lat' => $points[$i][0], 'lng' => $points[$i][1]];
            }
        }

        return ['lat' => end($points)[0], 'lng' => end($points)[1]];
    }
}
