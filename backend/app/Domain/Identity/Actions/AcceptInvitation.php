<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Audit\Audit;
use App\Domain\Identity\Models\Invitation;
use App\Domain\Identity\Models\User;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\CurrentOrganization;
use Illuminate\Support\Facades\DB;

class AcceptInvitation
{
    use PasswordValidationRules;

    /**
     * Join the invitation's organisation as $user, or as a new account created from the invitation.
     * A new account created from an emailed link counts as email-verified: opening the link proves it.
     *
     * @param  array{password?: string}  $input  required only when creating a new account
     */
    public function handle(Invitation $invitation, ?User $user, array $input = []): User
    {
        return DB::transaction(function () use ($invitation, $user, $input) {
            if (! $user) {
                $user = User::create([
                    'name' => $invitation->name,
                    'email' => $invitation->email,
                    'phone' => $invitation->phone,
                    'password' => $input['password'],
                ]);
                if ($invitation->email) {
                    $user->forceFill(['email_verified_at' => now()])->save();
                }
            }

            $organization = $invitation->organization()->firstOrFail();
            $organization->users()->syncWithoutDetaching([
                $user->id => ['status' => 'active', 'branch_id' => $invitation->branch_id, 'joined_at' => now()],
            ]);

            app(CurrentOrganization::class)->runAs($organization, function () use ($invitation, $user) {
                $user->syncRoles([$invitation->role_id]);
                $invitation->forceFill(['accepted_at' => now(), 'accepted_by' => $user->id])->save();
                Audit::record($user, 'member.joined', 'Joined as '.$invitation->role->name);

                // Invited from a driver record: that record now belongs to this login.
                if ($invitation->driver_id) {
                    Driver::findOrFail($invitation->driver_id)->forceFill(['user_id' => $user->id])->save();
                } elseif ($invitation->role->name === 'Driver') {
                    Driver::forMember($user, $invitation->branch_id);
                }
            });

            return $user;
        });
    }
}
