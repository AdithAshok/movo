<?php

namespace App\Domain\People\Models;

use App\Domain\Audit\Audited;
use App\Domain\Documents\Documents;
use App\Domain\Documents\ExpiryStatus;
use App\Domain\Documents\Models\Document;
use App\Domain\Identity\Models\User;
use App\Domain\People\Enums\DriverStatus;
use App\Domain\People\Enums\PayType;
use App\Domain\Tenancy\BelongsToOrganization;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Branch;
use Database\Factories\DriverFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property DriverStatus $status
 * @property PayType|null $pay_type
 * @property Carbon|null $licence_expiry
 * @property Carbon|null $date_of_birth
 * @property Carbon|null $joining_date
 * @property Carbon|null $archived_at
 * @property string|null $operator_name another tour operator's driver when set
 * @property string|null $location_notice the phone-location notice version agreed to
 * @property Carbon|null $location_consent_at
 */
#[UseFactory(DriverFactory::class)]
class Driver extends Model
{
    use Audited, BelongsToOrganization;

    /** @use HasFactory<DriverFactory> */
    use HasFactory;

    protected $fillable = [
        'branch_id', 'name', 'phone', 'address', 'date_of_birth', 'emergency_contact_name', 'emergency_contact_phone',
        'licence_no', 'licence_class', 'licence_expiry', 'joining_date', 'pay_type', 'pay_rate_minor',
        'daily_allowance_minor', 'status', 'notes',
    ];

    /** @return array<string, string|class-string> */
    protected function casts(): array
    {
        return [
            'status' => DriverStatus::class,
            'pay_type' => PayType::class,
            'licence_expiry' => 'date',
            'date_of_birth' => 'date',
            'joining_date' => 'date',
            'archived_at' => 'datetime',
            'location_consent_at' => 'datetime',
        ];
    }

    /**
     * Our own drivers, not other operators' drivers recorded for a hire-out.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOurs(Builder $query): void
    {
        $query->whereNull('operator_name');
    }

    /**
     * A member given the Driver role needs a driver record to appear in driver lists and get duties:
     * link the record with their mobile number, or create one. Runs inside the organisation's context.
     */
    public static function forMember(User $user, ?int $branchId = null): ?self
    {
        if ($found = self::where('user_id', $user->id)->first()) {
            return $found;
        }
        if (! $user->phone) {
            return null; // shortcut: no mobile number, no record; the office adds the driver by hand
        }

        $driver = self::where('phone', $user->phone)->whereNull('user_id')->first()
            ?? new self(['name' => $user->name, 'phone' => $user->phone, 'branch_id' => $branchId, 'status' => DriverStatus::Active]);
        $driver->forceFill(['user_id' => $user->id])->save();

        return $driver;
    }

    public function isOutside(): bool
    {
        return $this->operator_name !== null;
    }

    protected static function booted(): void
    {
        static::saved(function (Driver $driver) {
            Documents::syncDriverLicence($driver);
            Documents::ensureRequired($driver);
        });
    }

    /** @return MorphMany<Document, $this> */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function licenceStatus(): ExpiryStatus
    {
        return ExpiryStatus::for($this->licence_expiry, app(CurrentOrganization::class)->today());
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
