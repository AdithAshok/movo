<?php

namespace App\Domain\Maintenance;

use App\Domain\Expenses\Expenses;
use App\Domain\Fleet\Enums\Lifecycle;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\Maintenance\Models\MaintenanceJob;
use App\Domain\Maintenance\Models\ServiceSchedule;
use App\Domain\Maintenance\Notifications\ServiceReminders;
use App\Domain\Operations\Models\OdometerReading;
use App\Domain\Telemetry\Gps;
use App\Domain\Tenancy\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Service schedules, what is due, garage visits and service reminders.
 * A schedule item is due at whichever comes first: its km (from the latest odometer reading) or its date.
 */
final class Maintenance
{
    public const STATES = ['overdue' => 'Overdue', 'due_soon' => 'Due soon', 'unknown' => 'Not recorded', 'ok' => 'OK'];

    /** Create the default schedule items a vehicle does not have yet. */
    public static function setUpDefaults(Vehicle $vehicle): int
    {
        $existing = ServiceSchedule::where('vehicle_id', $vehicle->id)->pluck('label')->map(fn ($l) => mb_strtolower($l));
        $created = 0;
        foreach (config('maintenance.defaults') as [$label, $km, $months]) {
            if (! $existing->contains(mb_strtolower($label))) {
                ServiceSchedule::create(['vehicle_id' => $vehicle->id, 'label' => $label, 'every_km' => $km, 'every_months' => $months]);
                $created++;
            }
        }

        return $created;
    }

    /**
     * @return array{state: string, due_km: int|null, due_on: CarbonImmutable|null, text: string}
     */
    public static function status(ServiceSchedule $schedule, ?int $currentKm, CarbonImmutable $today): array
    {
        $dueKm = $schedule->every_km && $schedule->last_done_km !== null ? $schedule->last_done_km + $schedule->every_km : null;
        $dueOn = $schedule->every_months && $schedule->last_done_on
            ? CarbonImmutable::parse($schedule->last_done_on->toDateString(), $today->timezone)->addMonthsNoOverflow($schedule->every_months) : null;
        if ($dueKm === null && $dueOn === null) {
            return ['state' => 'unknown', 'due_km' => null, 'due_on' => null, 'text' => 'Record when it was last done to get reminders.'];
        }

        $kmLeft = $dueKm !== null && $currentKm !== null ? $dueKm - $currentKm : null;
        $daysLeft = $dueOn ? (int) $today->diffInDays($dueOn, false) : null;
        $state = match (true) {
            ($kmLeft !== null && $kmLeft <= 0) || ($daysLeft !== null && $daysLeft < 0) => 'overdue',
            ($kmLeft !== null && $kmLeft <= config('maintenance.due_soon_km')) || ($daysLeft !== null && $daysLeft <= config('maintenance.due_soon_days')) => 'due_soon',
            default => 'ok',
        };

        $due = collect([$dueKm !== null ? 'at '.number_format($dueKm).' km' : null, $dueOn ? 'by '.$dueOn->format('d M Y') : null])->filter()->implode(' or ');
        $left = collect([
            $kmLeft !== null ? ($kmLeft <= 0 ? number_format(-$kmLeft).' km overdue' : number_format($kmLeft).' km left') : null,
            $daysLeft !== null ? ($daysLeft < 0 ? abs($daysLeft).' days overdue' : ($daysLeft === 0 ? 'due today' : "{$daysLeft} days left")) : null,
        ])->filter()->implode(', ');

        return ['state' => $state, 'due_km' => $dueKm, 'due_on' => $dueOn, 'text' => "Due {$due} ({$left})."];
    }

    /**
     * Every active schedule item of every vehicle in use, most urgent first.
     *
     * @return Collection<int, array{schedule: ServiceSchedule, status: array{state: string, due_km: int|null, due_on: CarbonImmutable|null, text: string}, current_km: int|null}>
     */
    public static function dueList(CarbonImmutable $today, ?int $vehicleId = null): Collection
    {
        $schedules = ServiceSchedule::with('vehicle')->where('is_active', true)
            ->when($vehicleId, fn ($q) => $q->where('vehicle_id', $vehicleId))
            ->whereHas('vehicle', fn ($q) => $q->whereNull('archived_at')->where('lifecycle_status', '!=', Lifecycle::Sold))
            ->orderBy('id')->get();
        $km = self::currentKm($schedules->pluck('vehicle_id')->unique()->all());
        $order = array_flip(array_keys(self::STATES));

        return $schedules->map(fn (ServiceSchedule $s) => ['schedule' => $s, 'status' => self::status($s, $km[$s->vehicle_id] ?? null, $today), 'current_km' => $km[$s->vehicle_id] ?? null])
            ->sortBy(fn ($row) => [$order[$row['status']['state']], $row['status']['due_on']->timestamp ?? PHP_INT_MAX])->values();
    }

    /**
     * Record a garage visit. The odometer is saved as a reading, the items done restart their
     * schedule from this date and km, and the bill becomes a repair expense (so it reaches the books).
     *
     * @param  array{started_on: string, finished_on: string|null, odometer_km: int|null, garage: string|null, description: string|null}  $data
     * @param  list<int>  $doneScheduleIds
     * @param  array{amount: string, paid_by: string, paid_from_account_id: int|null}|null  $bill
     */
    public static function record(Vehicle $vehicle, array $data, array $doneScheduleIds, ?array $bill, User $by): MaintenanceJob
    {
        return DB::transaction(function () use ($vehicle, $data, $doneScheduleIds, $bill, $by) {
            Vehicle::lockForUpdate()->findOrFail($vehicle->id);
            $done = ServiceSchedule::where('vehicle_id', $vehicle->id)->whereIn('id', $doneScheduleIds)->get();

            if ($data['odometer_km'] !== null) {
                $latest = OdometerReading::latestFor($vehicle->id);
                if ($latest && $data['odometer_km'] < $latest->reading_km) {
                    throw ValidationException::withMessages(['odometer_km' => 'The odometer cannot go back: the last reading was '.number_format($latest->reading_km).' km.']);
                }
                OdometerReading::create(['vehicle_id' => $vehicle->id, 'reading_km' => $data['odometer_km'], 'read_at' => CarbonImmutable::parse($data['started_on'])->setTime(12, 0),
                    'source' => 'service', 'recorded_by' => $by->id]);
            }

            $expense = $bill ? Expenses::record([
                'spent_on' => $data['finished_on'] ?? $data['started_on'], 'category' => 'repair', 'amount' => $bill['amount'],
                'paid_by' => $bill['paid_by'], 'paid_from_account_id' => $bill['paid_from_account_id'], 'vehicle_id' => $vehicle->id,
                'description' => trim(($done->isNotEmpty() ? $done->pluck('label')->implode(', ') : 'Repair').($data['garage'] ? " at {$data['garage']}" : '')),
                'billable' => false,
            ], null, $by, $by->can('expenses.approve')) : null;

            $job = MaintenanceJob::create([...$data, 'vehicle_id' => $vehicle->id, 'done_items' => $done->pluck('label')->all(),
                'expense_id' => $expense?->id, 'recorded_by' => $by->id]);

            foreach ($done as $schedule) {
                $schedule->update(['last_done_on' => $data['started_on'], 'last_done_km' => $data['odometer_km'] ?? $schedule->last_done_km]);
            }

            return $job;
        });
    }

    /** Back on the road. */
    public static function finish(MaintenanceJob $job, string $date): void
    {
        if ($job->finished_on) {
            throw ValidationException::withMessages(['finished_on' => 'This visit is already finished.']);
        }
        if ($date < $job->started_on->toDateString()) {
            throw ValidationException::withMessages(['finished_on' => 'It cannot finish before it started.']);
        }
        $job->update(['finished_on' => $date]);
    }

    /**
     * Send due-soon and overdue items to everyone with maintenance.reminders, once per stage
     * (overdue items again each week). Run inside the organisation.
     */
    public static function sendReminders(Organization $organization, CarbonImmutable $today): int
    {
        $items = self::dueList($today)->filter(fn ($row) => in_array($row['status']['state'], ['overdue', 'due_soon'], true))
            ->map(function ($row) use ($today) {
                $s = $row['status'];
                $weeks = $s['state'] === 'overdue' && $s['due_on'] && $s['due_on']->lt($today) ? intdiv((int) $s['due_on']->diffInDays($today), 7) : 0;
                $row['key'] = substr("{$s['state']}|{$s['due_km']}|".$s['due_on']?->toDateString()."|{$weeks}", 0, 60);

                return $row;
            })
            ->reject(fn ($row) => $row['schedule']->reminded_key === $row['key'])->values();
        if ($items->isEmpty()) {
            return 0;
        }

        $recipients = $organization->users()->wherePivot('status', 'active')->get()
            ->filter(fn (User $user) => $user->unsetRelation('roles')->unsetRelation('permissions')->can('maintenance.reminders'))->values();
        if ($recipients->isEmpty()) {
            return 0;   // not marked as sent: whoever gets the permission later still hears about it
        }

        foreach ($items as $row) {
            $row['schedule']->forceFill(['reminded_key' => $row['key']])->saveQuietly();
        }
        $lines = $items->map(fn ($row) => [
            'vehicle_id' => $row['schedule']->vehicle_id,
            'text' => "{$row['schedule']->vehicle->displayRegistration()}: {$row['schedule']->label} ".mb_strtolower(self::STATES[$row['status']['state']]).'. '.$row['status']['text'],
            'urgent' => $row['status']['state'] === 'overdue',
        ])->all();
        foreach ($recipients as $user) {
            $user->notify(new ServiceReminders($organization, $lines));
        }

        return $items->count();
    }

    /**
     * @param  list<int>  $vehicleIds
     * @return array<int, int> vehicle id => highest odometer reading plus the km its GPS tracker counted since
     */
    public static function currentKm(array $vehicleIds): array
    {
        $km = [];
        foreach ($vehicleIds as $vehicleId) {
            if ($reading = OdometerReading::latestFor($vehicleId)) {
                $km[$vehicleId] = $reading->reading_km + (int) round(Gps::kmSince($vehicleId, $reading->read_at));
            }
        }

        return $km;
    }
}
