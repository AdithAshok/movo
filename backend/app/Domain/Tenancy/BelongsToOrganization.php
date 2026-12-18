<?php

namespace App\Domain\Tenancy;

use App\Domain\Tenancy\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Every tenant model uses this trait. Queries are limited to the current organisation,
 * new rows get its id, and both throw when there is no current organisation (fail closed).
 *
 * @mixin Model
 */
trait BelongsToOrganization
{
    public static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope('organization', function (Builder $query) {
            $query->where($query->qualifyColumn('organization_id'), app(CurrentOrganization::class)->require());
        });

        static::creating(function (self $model) {
            $current = app(CurrentOrganization::class)->require();
            $model->organization_id ??= $current;

            if ((int) $model->organization_id !== $current) {
                throw new LogicException('Cannot create '.$model::class.' for another organisation; use CurrentOrganization::runAs().');
            }
        });
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
