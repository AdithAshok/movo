<?php

namespace App\Domain\Operations\Models;

use App\Domain\Audit\Audited;
use App\Domain\Bookings\Models\Booking;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Operations\Enums\DutyStatus;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\BelongsToOrganization;
use Database\Factories\DutyFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property DutyStatus $status
 * @property Carbon $planned_start_at
 * @property Carbon $planned_end_at
 * @property Carbon|null $actual_start_at
 * @property Carbon|null $actual_end_at
 */
#[UseFactory(DutyFactory::class)]
class Duty extends Model
{
    use Audited, BelongsToOrganization, SoftDeletes;

    /** @use HasFactory<DutyFactory> */
    use HasFactory;

    protected $fillable = ['number', 'booking_id', 'vehicle_id', 'driver_id', 'driver_pay_minor', 'status', 'planned_start_at', 'planned_end_at', 'notes', 'assigned_by'];

    /** @var list<string> the phone's code is a credential: never in arrays or the change history */
    protected $hidden = ['phone_token_hash'];

    /** @var list<string> */
    public array $auditExclude = ['phone_token_hash'];

    /** @return array<string, string|class-string> */
    protected function casts(): array
    {
        return [
            'status' => DutyStatus::class,
            'planned_start_at' => 'datetime', 'planned_end_at' => 'datetime',
            'actual_start_at' => 'datetime', 'actual_end_at' => 'datetime', 'driver_pay_minor' => 'integer',
        ];
    }

    public function auditName(): string
    {
        return $this->number;
    }

    /** Active duties of $column (vehicle_id / driver_id) whose planned time overlaps [$from, $to). */
    public static function overlapping(string $column, int $id, Carbon $from, Carbon $to, ?int $ignoreId = null): ?self
    {
        return static::where($column, $id)
            ->whereIn('status', DutyStatus::blockingValues())
            ->where('planned_start_at', '<', $to)
            ->where('planned_end_at', '>', $from)
            ->when($ignoreId, fn (Builder $q) => $q->whereKeyNot($ignoreId))
            ->with('booking')
            ->first();
    }

    /** Distance from the start and end odometer readings, once both exist. */
    public function kilometres(): ?int
    {
        return $this->startReading && $this->endReading ? $this->endReading->reading_km - $this->startReading->reading_km : null;
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** @return BelongsTo<Driver, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    /** @return HasMany<DutyInspection, $this> */
    public function inspections(): HasMany
    {
        return $this->hasMany(DutyInspection::class)->orderBy('id');
    }

    /** @return HasMany<Expense, $this> */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class)->orderBy('spent_on')->orderBy('id');
    }

    /** @return BelongsTo<OdometerReading, $this> */
    public function startReading(): BelongsTo
    {
        return $this->belongsTo(OdometerReading::class, 'start_reading_id');
    }

    /** @return BelongsTo<OdometerReading, $this> */
    public function endReading(): BelongsTo
    {
        return $this->belongsTo(OdometerReading::class, 'end_reading_id');
    }
}
