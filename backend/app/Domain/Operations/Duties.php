<?php

namespace App\Domain\Operations;

use App\Domain\Audit\Audit;
use App\Domain\Bookings\Models\Booking;
use App\Domain\Documents\Documents;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Fleet\Enums\Lifecycle;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Notifications\Alert;
use App\Domain\Ledger\DriverAccounts;
use App\Domain\Operations\Enums\DutyStatus;
use App\Domain\Operations\Models\Duty;
use App\Domain\Operations\Models\OdometerReading;
use App\Domain\People\Enums\DriverStatus;
use App\Domain\People\Models\Driver;
use App\Domain\Telemetry\TripShares;
use App\Domain\Tenancy\CurrentOrganization;
use App\Support\Images;
use App\Support\Numbers;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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
        $duty = DB::transaction(function () use ($booking, $vehicleId, $driverId, $from, $to, $confirmed, $by, $driverPay) {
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

        $organization = app(CurrentOrganization::class)->get();
        $driverUser = $duty->driver?->user;
        if ($organization && $driverUser && $driverUser->id !== $by->id) {
            $driverUser->notify(new Alert($organization->id, "New duty {$duty->number}",
                trim(($booking ? $booking->route().' · ' : '').$from->copy()->timezone($organization->timezone)->format('D d M, g:i a').' · '.$duty->vehicle?->displayRegistration()),
                route('my.duties.show', $duty)));
        }

        return $duty;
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
        if ($driver->isOutside()) {
            // Another operator's driver: their licence is checked by their operator.
        } elseif ($licence === null) {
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

    /**
     * The office corrects a started or finished trip: when it really started and ended, and the odometer then.
     * Readings must still fit between the vehicle's other readings. The reason goes into the history.
     */
    public static function correct(Duty $duty, Carbon $startAt, int $startKm, ?Carbon $endAt, ?int $endKm, string $reason, User $by): void
    {
        $finished = $duty->status === DutyStatus::Completed;
        if (! $finished && $duty->status !== DutyStatus::InProgress) {
            throw ValidationException::withMessages(['correct' => 'Only a started or finished trip can be corrected.']);
        }
        if ($startAt->isFuture()) {
            throw ValidationException::withMessages(['start_at' => 'The start cannot be in the future.']);
        }
        if ($finished) {
            if ($endAt === null || $endKm === null) {
                throw ValidationException::withMessages(['end_at' => 'Give the end time and the closing reading.']);
            }
            if ($endAt->lte($startAt)) {
                throw ValidationException::withMessages(['end_at' => 'The end must be after the start.']);
            }
            if ($endAt->isFuture()) {
                throw ValidationException::withMessages(['end_at' => 'The end cannot be in the future.']);
            }
            if ($endKm < $startKm) {
                throw ValidationException::withMessages(['end_km' => 'The closing reading cannot be below the starting reading.']);
            }
            if ($endKm - $startKm > self::MAX_DUTY_KM) {
                throw ValidationException::withMessages(['end_km' => 'That is more than '.self::MAX_DUTY_KM.' km for one duty. Check the reading.']);
            }
        }

        // The vehicle's other readings, before and after this trip, still have to make sense.
        $others = OdometerReading::where('vehicle_id', $duty->vehicle_id)->where(fn ($q) => $q->whereNull('duty_id')->orWhere('duty_id', '!=', $duty->id));
        $before = (clone $others)->where('read_at', '<', $startAt)->orderByDesc('read_at')->first();
        if ($before && $startKm < $before->reading_km) {
            throw ValidationException::withMessages(['start_km' => "The vehicle read {$before->reading_km} km before this, on {$before->read_at->format('d M H:i')}."]);
        }
        $after = (clone $others)->where('read_at', '>', $endAt ?? $startAt)->orderBy('read_at')->first();
        if ($after && ($endKm ?? $startKm) > $after->reading_km) {
            throw ValidationException::withMessages([$finished ? 'end_km' : 'start_km' => "The vehicle read {$after->reading_km} km after this, on {$after->read_at->format('d M H:i')}."]);
        }

        DB::transaction(function () use ($duty, $startAt, $startKm, $endAt, $endKm, $finished, $reason) {
            $duty->startReading?->update(['reading_km' => $startKm, 'read_at' => $startAt]);
            if ($finished) {
                $duty->endReading?->update(['reading_km' => $endKm, 'read_at' => $endAt]);
            }
            $duty->forceFill(['actual_start_at' => $startAt, 'actual_end_at' => $finished ? $endAt : null])->save();
            // The field changes are in the history already (Audited); this entry says why.
            Audit::record($duty, 'corrected', "Trip corrected: {$reason}");
        });
    }

    /**
     * Remove a trip entered by mistake. It is hidden (soft-deleted), not erased: the driver's pay is
     * reversed in the books, its expenses stay on the vehicle without the trip, its odometer readings
     * go, and any passenger link stops.
     */
    public static function delete(Duty $duty, string $reason, User $by): void
    {
        DB::transaction(function () use ($duty, $reason, $by) {
            if ($duty->status === DutyStatus::Completed && $duty->driver_pay_minor) {
                $duty->forceFill(['driver_pay_minor' => 0])->save();
                DriverAccounts::syncPay($duty, $by);   // reverses the posted trip pay
            }
            Expense::where('duty_id', $duty->id)->update(['duty_id' => null]);
            TripShares::revoke($duty);
            $readings = OdometerReading::where('duty_id', $duty->id)->get();
            $duty->forceFill(['start_reading_id' => null, 'end_reading_id' => null])->save();
            $readings->each(function (OdometerReading $reading) {
                if ($reading->photo_path) {
                    Storage::disk('local')->delete($reading->photo_path);
                }
                $reading->delete();
            });
            Audit::record($duty, 'removed', "Trip deleted: {$reason}");
            $duty->delete();
        });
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
