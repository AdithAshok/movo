<?php

namespace App\Domain\Operations;

use App\Domain\Bookings\Models\Booking;
use App\Domain\Documents\Documents;
use App\Domain\Fleet\Enums\Lifecycle;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\Ledger\DriverAccounts;
use App\Domain\Operations\Enums\DutyStatus;
use App\Domain\Operations\Models\Duty;
use App\Domain\Operations\Models\OdometerReading;
use App\Domain\People\Enums\DriverStatus;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\CurrentOrganization;
use App\Support\Images;
use App\Support\Numbers;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Assigning, starting, ending and cancelling duties, with the checks that keep the fleet consistent. */
final class Duties
{
    public const MAX_DUTY_KM = 5000;   // larger jumps are almost always a typing mistake

    /**
     * Assign a vehicle and driver. Overlaps and unusable vehicles or drivers are refused; expired
     * licences or vehicle documents need $confirmed (the office may know a renewal is under way).
     * The vehicle and driver rows are locked so two people cannot book the same one at once.
     */
    public static function assign(?Booking $booking, int $vehicleId, int $driverId, Carbon $from, Carbon $to, bool $confirmed, User $by, ?int $driverPay = null): Duty
    {
        return DB::transaction(function () use ($booking, $vehicleId, $driverId, $from, $to, $confirmed, $by, $driverPay) {
            $vehicle = Vehicle::lockForUpdate()->findOrFail($vehicleId);
            $driver = Driver::lockForUpdate()->findOrFail($driverId);

            $blocks = self::blocks($vehicle, $driver, $from, $to);
            if ($blocks) {
                throw ValidationException::withMessages(['assignment' => $blocks]);
            }
            $warnings = self::warnings($vehicle, $driver, $from, $to);
            if ($warnings && ! $confirmed) {
                throw ValidationException::withMessages(['warnings' => $warnings]);
            }

            return Duty::create([
                'number' => Numbers::next('DS', $from),
                'booking_id' => $booking?->id,
                'vehicle_id' => $vehicle->id,
                'driver_id' => $driver->id,
                'status' => DutyStatus::Assigned,
                'planned_start_at' => $from,
                'planned_end_at' => $to,
                'assigned_by' => $by->id,
                'driver_pay_minor' => $driverPay,
            ]);
        });
    }

    /** @return list<string> reasons the assignment is impossible */
    public static function blocks(Vehicle $vehicle, Driver $driver, Carbon $from, Carbon $to, ?int $ignoreDutyId = null): array
    {
        $timezone = app(CurrentOrganization::class)->get()->timezone;
        $when = fn (Duty $d) => $d->planned_start_at->copy()->timezone($timezone)->format('d M H:i').' – '.$d->planned_end_at->copy()->timezone($timezone)->format('d M H:i');
        $blocks = [];

        if ($vehicle->archived_at || $vehicle->lifecycle_status !== Lifecycle::Active) {
            $blocks[] = "{$vehicle->displayRegistration()} is {$vehicle->status()->label()} and cannot take trips.";
        }
        if ($driver->archived_at || $driver->status !== DriverStatus::Active) {
            $blocks[] = "{$driver->name} is not an active driver.";
        }
        if ($clash = Duty::overlapping('vehicle_id', $vehicle->id, $from, $to, $ignoreDutyId)) {
            $blocks[] = "{$vehicle->displayRegistration()} is already on {$clash->number}".($clash->booking ? " ({$clash->booking->number})" : '').", {$when($clash)}.";
        }
        if ($clash = Duty::overlapping('driver_id', $driver->id, $from, $to, $ignoreDutyId)) {
            $blocks[] = "{$driver->name} is already driving {$clash->number}".($clash->booking ? " ({$clash->booking->number})" : '').", {$when($clash)}.";
        }

        return $blocks;
    }

    /** @return list<string> problems the office should confirm before assigning */
    public static function warnings(Vehicle $vehicle, Driver $driver, Carbon $from, Carbon $to): array
    {
        $timezone = app(CurrentOrganization::class)->get()->timezone;
        $start = $from->copy()->timezone($timezone)->toDateString();
        $end = $to->copy()->timezone($timezone)->toDateString();
        $warnings = [];

        $licence = $driver->licence_expiry?->toDateString();
        if ($licence === null) {
            $warnings[] = "{$driver->name} has no licence expiry date recorded.";
        } elseif ($licence < $start) {
            $warnings[] = "{$driver->name}'s licence expired on {$driver->licence_expiry->format('d M Y')}.";
        } elseif ($licence < $end) {
            $warnings[] = "{$driver->name}'s licence expires during the trip ({$driver->licence_expiry->format('d M Y')}).";
        }

        $documents = $vehicle->documents()->whereIn('type', Documents::expiringTypes())->whereNotNull('expires_on')->get();
        foreach ($documents as $document) {
            if ($document->expires_on->toDateString() < $end) {
                $warnings[] = "{$vehicle->displayRegistration()}: {$document->label()} ".($document->expires_on->toDateString() < $start ? 'expired' : 'expires').' on '.$document->expires_on->format('d M Y').'.';
            }
        }

        if ($job = $vehicle->maintenanceJobs()->whereNull('finished_on')->first()) {
            $warnings[] = "{$vehicle->displayRegistration()} has been in the garage since {$job->started_on->format('d M Y')}".($job->garage ? " ({$job->garage})" : '').'.';
        }

        return $warnings;
    }

    /** Record the starting odometer reading and put the duty in progress. */
    public static function start(Duty $duty, int $km, Carbon $at, ?UploadedFile $photo, User $by): void
    {
        if (! in_array($duty->status, [DutyStatus::Assigned, DutyStatus::Accepted], true)) {
            throw ValidationException::withMessages(['reading_km' => "This duty is {$duty->status->label()} and cannot be started."]);
        }

        DB::transaction(function () use ($duty, $km, $at, $photo, $by) {
            Vehicle::lockForUpdate()->findOrFail($duty->vehicle_id);
            $latest = OdometerReading::latestFor($duty->vehicle_id);
            if ($latest && $km < $latest->reading_km) {
                throw ValidationException::withMessages(['reading_km' => "The odometer cannot go back: the last reading for this vehicle was {$latest->reading_km} km."]);
            }

            $reading = self::reading($duty, $km, $at, 'duty_start', $photo, $by);
            $duty->forceFill(['status' => DutyStatus::InProgress, 'actual_start_at' => $at, 'start_reading_id' => $reading->id])->save();
        });
    }

    /** Record the closing reading; the distance is end minus start. */
    public static function end(Duty $duty, int $km, Carbon $at, ?UploadedFile $photo, ?string $acknowledgedBy, User $by): void
    {
        if ($duty->status !== DutyStatus::InProgress) {
            throw ValidationException::withMessages(['reading_km' => 'Start the duty before ending it.']);
        }
        $start = $duty->startReading()->firstOrFail();
        if ($km < $start->reading_km) {
            throw ValidationException::withMessages(['reading_km' => "The closing reading cannot be below the starting reading ({$start->reading_km} km)."]);
        }
        if ($km - $start->reading_km > self::MAX_DUTY_KM) {
            throw ValidationException::withMessages(['reading_km' => 'That is more than '.self::MAX_DUTY_KM.' km for one duty. Check the reading.']);
        }
        if ($duty->actual_start_at && $at->lt($duty->actual_start_at)) {
            throw ValidationException::withMessages(['read_at' => 'The end time cannot be before the start time.']);
        }

        DB::transaction(function () use ($duty, $km, $at, $photo, $acknowledgedBy, $by) {
            $reading = self::reading($duty, $km, $at, 'duty_end', $photo, $by);
            $duty->forceFill([
                'status' => DutyStatus::Completed, 'actual_end_at' => $at, 'end_reading_id' => $reading->id, 'customer_ack_name' => $acknowledgedBy,
            ])->save();
            DriverAccounts::syncPay($duty, $by);   // the trip pay is now owed to the driver
        });
    }

    public static function cancel(Duty $duty, string $reason): void
    {
        if (! in_array($duty->status, [DutyStatus::Assigned, DutyStatus::Accepted], true)) {
            throw ValidationException::withMessages(['cancel_reason' => 'Only duties that have not started can be cancelled.']);
        }
        $duty->forceFill(['status' => DutyStatus::Cancelled, 'cancel_reason' => $reason])->save();
    }

    private static function reading(Duty $duty, int $km, Carbon $at, string $source, ?UploadedFile $photo, User $by): OdometerReading
    {
        $path = $photo ? Images::storeJpeg($photo, "orgs/{$duty->organization_id}/odometer/{$duty->vehicle_id}")[0] : null;

        return OdometerReading::create([
            'vehicle_id' => $duty->vehicle_id, 'duty_id' => $duty->id, 'reading_km' => $km, 'read_at' => $at,
            'source' => $source, 'photo_path' => $path, 'recorded_by' => $by->id,
        ]);
    }
}
