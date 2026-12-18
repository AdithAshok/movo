<?php

namespace App\Support\Models;

use App\Domain\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property int $next_number
 */
class NumberSequence extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['series'];
}
