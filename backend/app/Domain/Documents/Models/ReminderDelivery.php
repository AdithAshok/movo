<?php

namespace App\Domain\Documents\Models;

use App\Domain\Tenancy\BelongsToOrganization;
use Database\Factories\ReminderDeliveryFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 */
#[UseFactory(ReminderDeliveryFactory::class)]
class ReminderDelivery extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<ReminderDeliveryFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = ['document_id', 'kind', 'due_on', 'recipients'];
}
