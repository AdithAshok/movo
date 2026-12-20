<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

// Roles are now Super admin (the owner), Admin, Office Staff and Driver. "Partner" had full access, so it
// becomes "Admin" in each business that has no Admin yet. Office Staff is added by movo:sync-permissions.
return new class extends Migration
{
    public function up(): void
    {
        $withAdmin = DB::table('roles')->where('name', 'Admin')->pluck('organization_id');
        DB::table('roles')->where('name', 'Partner')->whereNotIn('organization_id', $withAdmin)->update(['name' => 'Admin', 'updated_at' => now()]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('roles')->where('name', 'Admin')->update(['name' => 'Partner']);
    }
};
