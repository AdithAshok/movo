<?php

namespace App\Domain\Telemetry\Providers;

use Carbon\CarbonImmutable;
use RuntimeException;

/** A GPS vendor's API. Listed in config('gps.providers'). */
interface Provider
{
    /**
     * The vehicle's latest fix, read with its login on this vendor.
     *
     * @return array{fixed_at: CarbonImmutable, latitude: float, longitude: float, speed_kmh: int, heading: int|null, ignition: bool|null, device_km: float|null, extra?: array<string, scalar>|null}
     *
     * @throws RuntimeException with a message fit to show the user
     */
    public function latest(string $login, string $registration): array;
}
