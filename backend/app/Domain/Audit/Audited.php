<?php

namespace App\Domain\Audit;

use Illuminate\Database\Eloquent\Model;

/**
 * Records created / updated / deleted with field-level old and new values.
 * Use on tenant models; hidden attributes and $auditExclude are never logged.
 *
 * @mixin Model
 */
trait Audited
{
    public static function bootAudited(): void
    {
        static::created(fn (Model $model) => Audit::record($model, 'created', null,
            Audit::diff([], $model->getAttributes(), self::auditExcluded($model))));

        // In "updated" the original values are not yet synced, so getOriginal() still holds the old ones.
        static::updated(function (Model $model) {
            $changes = Audit::diff(
                array_intersect_key($model->getOriginal(), $model->getChanges()),
                $model->getChanges(),
                self::auditExcluded($model),
            );
            if ($changes) {
                Audit::record($model, 'updated', null, $changes);
            }
        });

        static::deleted(fn (Model $model) => Audit::record($model, 'deleted'));
    }

    /** @return list<string> */
    private static function auditExcluded(Model $model): array
    {
        return [...$model->getHidden(), ...(property_exists($model, 'auditExclude') ? $model->auditExclude : [])];
    }
}
