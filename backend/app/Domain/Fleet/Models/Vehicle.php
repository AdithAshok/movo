<?php

namespace App\Domain\Fleet\Models;

use App\Domain\Audit\Audited;
use App\Domain\Documents\Documents;
use App\Domain\Documents\Models\Document;
use App\Domain\Fleet\Enums\FuelType;
use App\Domain\Fleet\Enums\Lifecycle;
use App\Domain\Fleet\Enums\Ownership;
use App\Domain\Fleet\Enums\VehicleCategory;
use App\Domain\Fleet\Enums\VehicleStatus;
use App\Domain\Fleet\RegistrationNumber;
use App\Domain\Maintenance\Models\MaintenanceJob;
use App\Domain\Maintenance\Models\ServiceSchedule;
use App\Domain\Operations\Enums\DutyStatus;
use App\Domain\Operations\Models\Duty;
use App\Domain\Telemetry\Models\GpsTracker;
use App\Domain\Tenancy\BelongsToOrganization;
use App\Domain\Tenancy\Models\Branch;
use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property VehicleCategory $category
 * @property FuelType $fuel_type
 * @property Ownership $ownership_type
 * @property Lifecycle $lifecycle_status
 * @property Carbon|null $purchase_date
 * @property string|null $loan_lender
 * @property string|null $loan_rate % a year (decimal string)
 * @property int|null $loan_emi_minor
 * @property string $depreciation_rate % a year, written-down value (decimal string)
 * @property Carbon|null $archived_at
 */
#[UseFactory(VehicleFactory::class)]
class Vehicle extends Model
{
    use Audited, BelongsToOrganization;

    /** @use HasFactory<VehicleFactory> */
    use HasFactory;

    public const MAX_PHOTOS = 5;

    protected $fillable = [
        'branch_id', 'registration_no', 'make', 'model', 'variant', 'manufacture_year', 'category',
        'seating_capacity', 'fuel_type', 'tank_litres', 'is_ac', 'color', 'ownership_type', 'chassis_no', 'engine_no',
        'purchase_date', 'purchase_price_minor', 'lifecycle_status', 'notes',
    ];

    /** @return array<string, string|class-string> */
    protected function casts(): array
    {
        return [
            'category' => VehicleCategory::class,
            'fuel_type' => FuelType::class,
            'ownership_type' => Ownership::class,
            'lifecycle_status' => Lifecycle::class,
            'is_ac' => 'boolean',
            'purchase_date' => 'date',
            'archived_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::created(fn (Vehicle $vehicle) => Documents::ensureRequired($vehicle));
    }

    /** @return MorphMany<Document, $this> */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    /**
     * Derived, never stored. On trip / Booked come from duties; lists load them in one query
     * with withDutyFlags(), single pages query on demand.
     */
    public function status(): VehicleStatus
    {
        return match (true) {
            $this->archived_at !== null => VehicleStatus::Archived,
            $this->lifecycle_status === Lifecycle::Sold => VehicleStatus::Sold,
            $this->lifecycle_status === Lifecycle::Inactive => VehicleStatus::Inactive,
            (bool) ($this->in_garage ?? $this->maintenanceJobs()->whereNull('finished_on')->exists()) => VehicleStatus::InMaintenance,
            (bool) ($this->on_trip ?? $this->duties()->where('status', DutyStatus::InProgress)->exists()) => VehicleStatus::OnTrip,
            (bool) ($this->booked_now ?? self::bookedNow($this->duties()->getQuery())->exists()) => VehicleStatus::Booked,
            default => VehicleStatus::Available,
        };
    }

    /**
     * @param  Builder<Vehicle>  $query
     */
    public function scopeWithDutyFlags(Builder $query): void
    {
        $query->withExists([
            'duties as on_trip' => fn (Builder $q) => $q->where('status', DutyStatus::InProgress),
            'duties as booked_now' => fn (Builder $q) => self::bookedNow($q),
            'maintenanceJobs as in_garage' => fn (Builder $q) => $q->whereNull('finished_on'),
        ]);
    }

    /**
     * Duties scheduled for right now that have not started.
     *
     * @param  Builder<Duty>  $duties
     * @return Builder<Duty>
     */
    private static function bookedNow(Builder $duties): Builder
    {
        return $duties->whereIn('status', [DutyStatus::Assigned->value, DutyStatus::Accepted->value])
            ->where('planned_start_at', '<=', now())->where('planned_end_at', '>', now());
    }

    /** @return HasOne<GpsTracker, $this> */
    public function gpsTracker(): HasOne
    {
        return $this->hasOne(GpsTracker::class);
    }

    /** @return HasMany<MaintenanceJob, $this> */
    public function maintenanceJobs(): HasMany
    {
        return $this->hasMany(MaintenanceJob::class)->orderByDesc('started_on')->orderByDesc('id');
    }

    /** @return HasMany<ServiceSchedule, $this> */
    public function serviceSchedules(): HasMany
    {
        return $this->hasMany(ServiceSchedule::class)->orderBy('id');
    }

    /** @return HasMany<Duty, $this> */
    public function duties(): HasMany
    {
        return $this->hasMany(Duty::class);
    }

    /** How the audit log names this record. */
    public function auditName(): string
    {
        return $this->displayRegistration();
    }

    public function displayRegistration(): string
    {
        return RegistrationNumber::display($this->registration_no);
    }

    /** "Tata Winger 9+D" style summary. */
    public function title(): string
    {
        return trim("{$this->make} {$this->model} {$this->variant}");
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasMany<VehiclePhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(VehiclePhoto::class)->orderBy('id');
    }
}
