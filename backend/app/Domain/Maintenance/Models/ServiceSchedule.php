<?php

namespace App\Domain\Maintenance\Models;

use App\Domain\Audit\Audited;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Tenancy\BelongsToOrganization;
use Database\Factories\ServiceScheduleFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property int|null $every_km
 * @property int|null $every_months
 * @property Carbon|null $last_done_on
 * @property int|null $last_done_km
 * @property bool $is_active
 */
#[UseFactory(ServiceScheduleFactory::class)]
class ServiceSchedule extends Model
{
    use Audited, BelongsToOrganization;

    /** @use HasFactory<ServiceScheduleFactory> */
    use HasFactory;

    protected $fillable = ['vehicle_id', 'label', 'every_km', 'every_months', 'last_done_on', 'last_done_km', 'is_active'];

    /** @var list<string> bookkeeping for reminders, not a change anyone makes */
    public array $auditExclude = ['reminded_key'];

    /** @var array<string, mixed> a new model does not read the column default back */
    protected $attributes = ['is_active' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['last_done_on' => 'date', 'every_km' => 'integer', 'every_months' => 'integer', 'last_done_km' => 'integer', 'is_active' => 'boolean'];
    }

    public function auditName(): string
    {
        return $this->label;
    }

    /** "Every 15,000 km or 12 months". */
    public function interval(): string
    {
        return 'Every '.collect([
            $this->every_km ? number_format($this->every_km).' km' : null,
            $this->every_months ? $this->every_months.' month'.($this->every_months === 1 ? '' : 's') : null,
        ])->filter()->implode(' or ');
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }
}
