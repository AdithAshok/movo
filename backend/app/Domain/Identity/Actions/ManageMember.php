<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Audit\Audit;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Roles;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Branch;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Role, branch and status changes for a member of the current organisation. */
class ManageMember
{
    public function __construct(private CurrentOrganization $current) {}

    public function update(User $member, Role $role, ?int $branchId, User $actor): void
    {
        $this->guardOwnerRemoval($member, $actor, $role->name !== Roles::ownerName());

        $branchName = fn (?int $id) => $id ? Branch::find($id)?->name : 'All branches';
        $before = [
            'role' => $member->getRoleNames()->first(),
            'branch' => $branchName($this->current->get()->users()->whereKey($member->id)->value('organization_user.branch_id')),
        ];

        DB::transaction(function () use ($member, $role, $branchId, $before, $branchName) {
            $member->syncRoles([$role]);
            $this->current->get()->users()->updateExistingPivot($member->id, ['branch_id' => $branchId]);
            if ($role->name === 'Driver') {
                Driver::forMember($member, $branchId);
            }

            $changes = Audit::diff($before, ['role' => $role->name, 'branch' => $branchName($branchId)]);
            if ($changes) {
                Audit::record($member, 'member.updated', null, $changes);
            }
        });
    }

    public function deactivate(User $member, User $actor): void
    {
        $this->guardOwnerRemoval($member, $actor, true);

        $this->current->get()->users()->updateExistingPivot($member->id, ['status' => 'disabled']);
        Audit::record($member, 'member.deactivated');

        // Signed out everywhere unless they still work for another organisation; there the
        // per-request membership check moves them to an organisation they still belong to.
        if (! $member->organizations()->wherePivot('status', 'active')->exists()) {
            DB::table('sessions')->where('user_id', $member->id)->delete();
            $member->forceFill(['remember_token' => null])->save();
        }
    }

    public function reactivate(User $member): void
    {
        $this->current->get()->users()->updateExistingPivot($member->id, ['status' => 'active']);
        Audit::record($member, 'member.reactivated');
    }

    /** Nobody removes themselves, and an organisation always keeps at least one active Owner. */
    private function guardOwnerRemoval(User $member, User $actor, bool $losesOwnership): void
    {
        if ($member->hasRole(Roles::ownerName()) && ! $actor->hasRole(Roles::ownerName())) {
            throw ValidationException::withMessages(['member' => 'Only an owner can change another owner.']);
        }

        if ($member->is($actor) && $losesOwnership) {
            throw ValidationException::withMessages(['member' => 'You cannot remove your own access. Ask another owner.']);
        }

        if ($losesOwnership && $member->hasRole(Roles::ownerName())) {
            $activeOwners = $this->current->get()->users()->wherePivot('status', 'active')
                ->whereHas('roles', fn ($q) => $q->where('name', Roles::ownerName())
                    ->where('roles.organization_id', $this->current->id()))
                ->count();

            if ($activeOwners <= 1) {
                throw ValidationException::withMessages(['member' => 'This is the only owner. Make someone else an owner first.']);
            }
        }
    }
}
