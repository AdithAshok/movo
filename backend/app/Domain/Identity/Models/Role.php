<?php

namespace App\Domain\Identity\Models;

use Spatie\Permission\Models\Role as SpatieRole;

/**
 * A role inside one organisation (spatie "teams" keyed by organization_id).
 * Not tenant-scoped on purpose: spatie loads roles across organisations for its permission cache.
 * Filter by organization_id explicitly when listing roles.
 *
 * @property int $organization_id
 */
class Role extends SpatieRole
{
    /** The name people see: the locked owner role is "Super admin". */
    public function label(): string
    {
        return $this->name === config('permissions.owner_role') ? 'Super admin' : $this->name;
    }
}
