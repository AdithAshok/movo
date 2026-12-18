<?php

namespace App\Domain\Telemetry;

use App\Domain\Identity\Models\User;
use App\Domain\Operations\Enums\DutyStatus;
use App\Domain\Operations\Models\Duty;
use App\Domain\Telemetry\Models\GpsTracker;
use App\Domain\Telemetry\Models\VehiclePosition;
use App\Domain\Telemetry\Notifications\MovementAlert;
use App\Domain\Telemetry\Providers\Provider;
use App\Domain\Telemetry\Providers\TooSoon;
use App\Domain\Tenancy\CurrentOrganization;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Reads vehicle positions from each tracker's vendor and answers where vehicles are. Runs inside an organisation. */
final class Gps
{
    /** state => [label, tone, icon] */
    public const STATES = [
        'moving' => ['Moving', 'success', 'navigation'],
        'idle' => ['Engine on, standing', 'warning', 'timer'],
        'parked' => ['Parked', 'neutral', 'square-parking'],
        'stale' => ['Not reporting', 'danger', 'wifi-off'],
        'none' => ['No position yet', 'neutral', 'map-pin-off'],
    ];

    /**
     * Ask the vendor for every active tracker of the current organisation, at most once per
     * gps.poll_seconds. Returns the number of new positions saved.
     */
    public static function poll(): int
    {
        $organizationId = app(CurrentOrganization::class)->require();
        if (! Cache::add("gps:polled:{$organizationId}", true, (int) config('gps.poll_seconds'))) {
            return 0;
        }

        return GpsTracker::with('vehicle')->where('is_active', true)
            ->whereHas('vehicle', fn ($q) => $q->whereNull('archived_at'))->get()
            ->sum(fn (GpsTracker $tracker) => self::pollOne($tracker) ? 1 : 0);
    }

    /** One tracker: saves a new fix (true), or records why it failed. Throws nothing. */
    public static function pollOne(GpsTracker $tracker): bool
    {
        try {
            $class = config("gps.providers.{$tracker->provider}.class");
            if (! is_string($class) || ! is_a($class, Provider::class, true)) {
                throw new RuntimeException('This GPS provider is no longer supported.');
            }
            $fix = app($class)->latest($tracker->credential, $tracker->vehicle->registration_no);
        } catch (TooSoon) {
            return false;
        } catch (RuntimeException $e) {
            $tracker->forceFill(['last_polled_at' => now(), 'last_error' => mb_substr($e->getMessage(), 0, 255)])->saveQuietly();

            return false;
        }

        // The vendor repeats the last fix while the device is asleep; the unique key keeps one copy.
        $position = VehiclePosition::createOrFirst(['vehicle_id' => $tracker->vehicle_id, 'fixed_at' => $fix['fixed_at']], $fix);
        $tracker->forceFill(['last_polled_at' => now(), 'last_error' => null])->saveQuietly();
        if ($position->wasRecentlyCreated) {
            self::alertIfMovingWithoutDuty($tracker, $position);
        }

        return $position->wasRecentlyCreated;
    }

    /**
     * Latest position of each vehicle.
     *
     * @param  list<int>  $vehicleIds
     * @return Collection<int, VehiclePosition> keyed by vehicle id
     */
    public static function latest(array $vehicleIds): Collection
    {
        // Vendors give only the latest fix, so the newest row is the latest fix.
        $ids = VehiclePosition::whereIn('vehicle_id', $vehicleIds)->groupBy('vehicle_id')->selectRaw('MAX(id) AS id')->pluck('id');

        return VehiclePosition::whereIn('id', $ids)->get()->keyBy('vehicle_id');
    }

    /** A key of STATES. A tracker that sleeps with the ignition off is Parked, not Not reporting. */
    public static function state(?VehiclePosition $position): string
    {
        return match (true) {
            $position === null => 'none',
            $position->fixed_at->lt(now()->subMinutes((int) config('gps.stale_minutes'))) => $position->ignition === false ? 'parked' : 'stale',
            $position->speed_kmh >= (int) config('gps.moving_kmh') => 'moving',
            $position->ignition === true => 'idle',
            default => 'parked',
        };
    }

    /**
     * Distance the tracker counted during the duty, or null without enough fixes. Starts from the
     * last fix before the duty (the counter does not move while parked); a counter reset is skipped.
     */
    public static function dutyKm(Duty $duty): ?int
    {
        if ($duty->actual_start_at === null) {
            return null;
        }
        $positions = VehiclePosition::where('vehicle_id', $duty->vehicle_id)->whereNotNull('device_km');
        $before = (clone $positions)->where('fixed_at', '<=', $duty->actual_start_at)->latest('fixed_at')->value('device_km');
        $during = $positions->whereBetween('fixed_at', [$duty->actual_start_at, $duty->actual_end_at ?? now()])
            ->orderBy('fixed_at')->pluck('device_km')->map(fn ($km) => (float) $km);
        $counts = $before === null ? $during : $during->prepend((float) $before);
        if ($counts->count() < 2) {
            return null;
        }

        $km = 0.0;
        for ($i = 1; $i < $counts->count(); $i++) {
            $km += max(0.0, $counts[$i] - $counts[$i - 1]);
        }

        return (int) round($km);
    }

    /**
     * Km the tracker counted since a moment (an odometer reading), from the last fix before it, or the first after
     * when the tracker came later. Like dutyKm only forward steps count, so a counter reset or a new tracker is skipped.
     */
    public static function kmSince(int $vehicleId, CarbonInterface $at): float
    {
        $positions = VehiclePosition::where('vehicle_id', $vehicleId)->whereNotNull('device_km');
        $from = (clone $positions)->where('fixed_at', '<=', $at)->max('fixed_at') ?? $at;
        $steps = $positions->where('fixed_at', '>=', $from)->toBase()
            ->selectRaw('device_km - LAG(device_km) OVER (ORDER BY fixed_at, id) AS step');

        return (float) DB::query()->fromSub($steps, 'steps')->where('step', '>', 0)->sum('step');
    }

    /** True when GPS km and odometer km differ by more than gps.km_mismatch_percent. */
    public static function kmMismatch(?int $gpsKm, ?int $odometerKm): bool
    {
        return $gpsKm !== null && $odometerKm !== null && $odometerKm > 0
            && abs($gpsKm - $odometerKm) * 100 > $odometerKm * (int) config('gps.km_mismatch_percent');
    }

    public static function mapUrl(VehiclePosition $position): string
    {
        return "https://www.google.com/maps/search/?api=1&query={$position->latitude},{$position->longitude}";
    }

    /** "Unauthorised movement": a fresh fix at speed while the vehicle has no duty in progress. */
    private static function alertIfMovingWithoutDuty(GpsTracker $tracker, VehiclePosition $position): void
    {
        if ($position->speed_kmh < (int) config('gps.alert_kmh')
            || $position->fixed_at->lt(now()->subMinutes((int) config('gps.stale_minutes')))
            || $tracker->alerted_at?->gt(now()->subMinutes((int) config('gps.alert_quiet_minutes')))
            || Duty::where('vehicle_id', $tracker->vehicle_id)->where('status', DutyStatus::InProgress)->exists()) {
            return;
        }

        $organization = app(CurrentOrganization::class)->get() ?? throw new RuntimeException('No organisation.');
        $recipients = $organization->users()->wherePivot('status', 'active')->get()
            ->filter(fn (User $user) => $user->unsetRelation('roles')->unsetRelation('permissions')->can('gps.alerts'));
        if ($recipients->isEmpty()) {
            return;
        }

        $tracker->forceFill(['alerted_at' => now()])->saveQuietly();
        foreach ($recipients as $user) {
            $user->notify(new MovementAlert($organization, $tracker->vehicle, $position));
        }
    }
}
