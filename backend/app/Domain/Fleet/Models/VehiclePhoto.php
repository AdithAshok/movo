<?php

namespace App\Domain\Fleet\Models;

use App\Domain\Audit\Audited;
use App\Domain\Tenancy\BelongsToOrganization;
use Database\Factories\VehiclePhotoFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 */
#[UseFactory(VehiclePhotoFactory::class)]
class VehiclePhoto extends Model
{
    use Audited, BelongsToOrganization;

    /** @use HasFactory<VehiclePhotoFactory> */
    use HasFactory;

    protected $fillable = ['vehicle_id', 'path', 'size', 'uploaded_by'];

    /**
     * The storage path is internal; the audit shows that a photo was added or removed.
     *
     * @var list<string>
     */
    public array $auditExclude = ['path'];

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }
}
