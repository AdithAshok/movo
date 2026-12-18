<?php

namespace App\Domain\Tenancy\Models;

use App\Domain\Audit\Audited;
use App\Domain\Tenancy\BelongsToOrganization;
use Database\Factories\BranchFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 */
#[UseFactory(BranchFactory::class)]
class Branch extends Model
{
    use Audited, BelongsToOrganization;

    /** @use HasFactory<BranchFactory> */
    use HasFactory;

    protected $fillable = ['name', 'code', 'gstin', 'state_code', 'address', 'is_head_office', 'archived_at'];

    protected function casts(): array
    {
        return ['is_head_office' => 'boolean', 'archived_at' => 'datetime'];
    }
}
