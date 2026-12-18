<?php

namespace App\Domain\Telemetry\Providers;

use App\Domain\Fleet\RegistrationNumber;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Navilap: GET with a "username" header returns {status: "SUCCESS", data: [{vehicleNo, latitude, longitude,
 * speed, direction, ignition, timestamp (epoch ms), totalGpsOdometer, totalGpsDuration, ...}]}. Only the latest fix, no history.
 * Checked against a real drive (KL18AJ8004, 30 Nov 2026): totalGpsOdometer is km counted since the tracker was fitted,
 * not the vehicle's odometer (tracker 420.6 when the dashboard showed 3388); totalGpsDuration is engine-on seconds.
 */
class Navilap implements Provider
{
    public function latest(string $login, string $registration): array
    {
        try {
            $response = Http::withHeaders(['username' => $login])->acceptJson()->timeout(10)->get((string) config('gps.providers.navilap.url'));
        } catch (ConnectionException) {
            throw new RuntimeException('Could not reach Navilap. Try again in a minute.');
        }
        if ($response->json('code') === 406) {   // "Too many api hit": one call per minute per username
            throw new TooSoon('Navilap allows one check a minute.');
        }
        $rows = $response->json('data');
        if (! $response->successful() || $response->json('status') !== 'SUCCESS' || ! is_array($rows) || $rows === []) {
            throw new RuntimeException('Navilap did not return a position for this username.');
        }

        // A login may cover several vehicles: take the one with this registration, or the only one.
        $plate = RegistrationNumber::normalize($registration);
        $row = collect($rows)->first(fn ($r) => is_array($r) && RegistrationNumber::normalize((string) ($r['vehicleNo'] ?? '')) === $plate)
            ?? (count($rows) === 1 ? $rows[0] : null);
        if (! is_array($row)) {
            throw new RuntimeException('This Navilap username has no vehicle '.RegistrationNumber::display($plate).'.');
        }

        $lat = $row['latitude'] ?? null;
        $lng = $row['longitude'] ?? null;
        $ms = $row['timestamp'] ?? null;
        if (! is_numeric($lat) || ! is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180
            || ((float) $lat === 0.0 && (float) $lng === 0.0) || ! is_numeric($ms)) {
            throw new RuntimeException('Navilap sent a position MOVO cannot read.');
        }
        $fixedAt = CarbonImmutable::createFromTimestampMs((int) $ms, 'UTC');
        if ($fixedAt->gt(now()->addDay()) || $fixedAt->year < 2020) {
            throw new RuntimeException('Navilap sent a position with a wrong date.');
        }

        return [
            'fixed_at' => $fixedAt,
            'latitude' => round((float) $lat, 6),
            'longitude' => round((float) $lng, 6),
            'speed_kmh' => is_numeric($row['speed'] ?? null) ? max(0, min(400, (int) round((float) $row['speed']))) : 0,
            'heading' => is_numeric($row['direction'] ?? null) ? (((int) round((float) $row['direction'])) % 360 + 360) % 360 : null,
            'ignition' => is_bool($row['ignition'] ?? null) ? $row['ignition'] : null,
            'device_km' => is_numeric($row['totalGpsOdometer'] ?? null) && $row['totalGpsOdometer'] >= 0 ? round((float) $row['totalGpsOdometer'], 3) : null,
            'extra' => self::extra($row),
        ];
    }

    /**
     * Every other reading in the reply (totalGpsDuration in engine-on seconds, vehicleStatus, and whatever a future tracker adds),
     * so new readings are kept without code changes. Identity fields and the ones mapped above are left out.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, scalar>|null
     */
    private static function extra(array $row): ?array
    {
        $mapped = ['speed', 'latitude', 'longitude', 'ignition', 'totalGpsOdometer', 'timestamp', 'direction', 'vehicleNo', 'alias', 'imei', 'vendor'];
        $extra = array_slice(array_filter(array_diff_key($row, array_flip($mapped)), 'is_scalar'), 0, 40, true);

        return $extra === [] ? null : $extra;
    }
}
