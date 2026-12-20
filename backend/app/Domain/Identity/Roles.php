<?php

namespace App\Domain\Identity;

use App\Domain\Identity\Models\Role;
use App\Domain\Tenancy\Models\Organization;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/** Role templates and permission catalogue from config/permissions.php. */
final class Roles
{
    /** @return list<string> */
    public static function permissionNames(): array
    {
        return array_keys(array_merge(...array_values(config('permissions.groups'))));
    }

    /** @return list<string> */
    public static function templatePermissions(string $template): array
    {
        $names = config("permissions.templates.{$template}", []);

        return $names === ['*'] ? self::permissionNames() : $names;
    }

    public static function ownerName(): string
    {
        return config('permissions.owner_role');
    }

    /** Give a new organisation its Owner role and a copy of every template role. */
    public static function setUpOrganization(Organization $organization): void
    {
        self::sync();  // never create permissions behind sync's back, or existing organisations would miss them

        DB::transaction(function () use ($organization) {
            Role::create(['name' => self::ownerName(), 'guard_name' => 'web', 'organization_id' => $organization->id]);

            $have = Role::where('organization_id', $organization->id)->pluck('name')->all();   // sync() may have made them already
            foreach (array_diff(array_keys(config('permissions.templates')), $have) as $template) {
                Role::create(['name' => $template, 'guard_name' => 'web', 'organization_id' => $organization->id])
                    ->syncPermissions(self::templatePermissions($template));
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Create permissions added to the catalogue since the last sync, and grant each new one to
     * every organisation's role whose template lists it. A template role an organisation does not
     * have yet (a template added later) is created for it. Existing grants are never touched, so
     * an owner's edits to a role survive.
     *
     * @return list<string> the newly created permission names
     */
    public static function sync(): array
    {
        $existing = Permission::where('guard_name', 'web')->pluck('name')->all();
        $new = array_values(array_diff(self::permissionNames(), $existing));

        DB::transaction(function () use ($new) {
            foreach ($new as $name) {
                Permission::create(['name' => $name, 'guard_name' => 'web']);
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            // Template roles added since an organisation was set up (e.g. Office Staff).
            foreach (Organization::pluck('id') as $organizationId) {
                $have = Role::where('organization_id', $organizationId)->pluck('name')->all();
                foreach (array_diff(array_keys(config('permissions.templates')), $have) as $template) {
                    Role::create(['name' => $template, 'guard_name' => 'web', 'organization_id' => $organizationId])
                        ->syncPermissions(self::templatePermissions($template));
                }
            }

            foreach ($new as $name) {
                $permission = Permission::findByName($name, 'web');

                foreach (array_keys(config('permissions.templates')) as $template) {
                    if (in_array($name, self::templatePermissions($template), true)) {
                        Role::with('permissions')->where('name', $template)->get()->each->givePermissionTo($permission);
                    }
                }
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $new;
    }
}
