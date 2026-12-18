<?php

namespace App\Domain\Maintenance\Models;

use App\Domain\Audit\Audited;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\BelongsToOrganization;
use Database\Factories\MaintenanceJobFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A visit to the garage: what was done, at what odometer, by whom, and the bill. While it has no
 * finished date the vehicle is "In maintenance".
 *
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property Carbon $started_on
 * @property Carbon|null $finished_on
 * @property list<string> $done_items
 */
#[UseFactory(MaintenanceJobFactory::class)]
class MaintenanceJob extends Model
{
    use Audited, BelongsToOrganization;

    /** @use HasFactory<MaintenanceJobFactory> */
    use HasFactory;

    protected $fillable = ['vehicle_id', 'started_on', 'finished_on', 'odometer_km', 'garage', 'description', 'done_items', 'expense_id', 'recorded_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['started_on' => 'date', 'finished_on' => 'date', 'done_items' => 'array', 'odometer_km' => 'integer'];
    }

    public function auditName(): string
    {
        return 'Service on '.$this->started_on->format('d M Y');
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** @return BelongsTo<Expense, $this> */
    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
