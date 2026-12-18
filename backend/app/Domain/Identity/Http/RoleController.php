<?php

namespace App\Domain\Identity\Http;

use App\Domain\Audit\Audit;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Roles;
use App\Domain\Tenancy\CurrentOrganization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Spatie\Permission\PermissionRegistrar;

class RoleController
{
    public function __construct(private CurrentOrganization $current) {}

    public function index(): View
    {
        return view('settings.roles', [
            'roles' => Role::where('organization_id', $this->current->id())->withCount(['users', 'permissions'])->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:50', $this->uniqueName()]]);

        // Name uniqueness within the organisation is validated above.
        $role = Role::query()->create(['name' => $data['name'], 'guard_name' => 'web', 'organization_id' => $this->current->id()]);
        Audit::record($role, 'created', null, ['name' => [null, $role->name]]);

        return to_route('roles.edit', $role)->with('status', "Role {$role->name} created. Choose what it can do.");
    }

    public function edit(Role $role): View
    {
        $this->editable($role);

        return view('settings.role', ['role' => $role, 'granted' => $role->permissions->pluck('name')->all()]);
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $this->editable($role);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50', $this->uniqueName()->ignore($role->id)],
            'permissions' => ['array'],
            'permissions.*' => [Rule::in(Roles::permissionNames())],
        ]);

        $oldName = $role->name;
        $oldPermissions = $role->permissions->pluck('name')->all();
        $newPermissions = $data['permissions'] ?? [];

        DB::transaction(function () use ($role, $data, $oldName, $oldPermissions, $newPermissions) {
            $role->update(['name' => $data['name']]);
            $role->syncPermissions($newPermissions);

            $changes = Audit::diff(['name' => $oldName], ['name' => $role->name]);
            $granted = array_diff($newPermissions, $oldPermissions);
            $removed = array_diff($oldPermissions, $newPermissions);
            if ($granted) {
                $changes['granted'] = [null, implode(', ', $granted)];
            }
            if ($removed) {
                $changes['removed'] = [implode(', ', $removed), null];
            }
            if ($changes) {
                Audit::record($role, 'updated', null, $changes);
            }
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return to_route('roles.index')->with('status', "Role {$role->name} saved.");
    }

    public function destroy(Role $role): RedirectResponse
    {
        $this->editable($role);
        if ($role->users()->exists()) {
            throw ValidationException::withMessages(['role' => 'Move the members of this role to another role first.']);
        }

        Audit::record($role, 'deleted', $role->name);
        $role->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return to_route('roles.index')->with('status', "Role {$role->name} deleted.");
    }

    /** Roles of other organisations are not found; the Owner role is locked. */
    private function editable(Role $role): void
    {
        abort_unless($role->organization_id === $this->current->id(), 404);
        abort_if($role->name === Roles::ownerName(), 403, 'The Owner role always has full access and cannot be changed.');
    }

    private function uniqueName(): Unique
    {
        return Rule::unique('roles', 'name')->where('organization_id', $this->current->id())->where('guard_name', 'web');
    }
}
