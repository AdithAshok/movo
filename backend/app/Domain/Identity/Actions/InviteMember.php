<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\Invitation;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Notifications\InvitationNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Creates an invitation and returns the one-time link. Email invitations are also mailed;
 * mobile-only invitations are shared by the inviter (e.g. WhatsApp) until SMS is set up.
 */
class InviteMember
{
    /** @param array{name: string, email: ?string, phone: ?string, role_id: int, branch_id: ?int, driver_id?: int} $data */
    public function handle(array $data, User $inviter): string
    {
        $token = Str::random(48);

        $invitation = Invitation::create([
            ...$data,
            'token_hash' => hash('sha256', $token),
            'invited_by' => $inviter->id,
            'expires_at' => now()->addDays(Invitation::VALID_DAYS),
        ]);

        $link = route('invitations.show', $token);

        if ($invitation->email) {
            Notification::route('mail', $invitation->email)->notify(new InvitationNotification($invitation, $link));
        }

        return $link;
    }

    /** Replace the token of a pending invitation (the old link stops working) and resend it. */
    public function renew(Invitation $invitation): string
    {
        $token = Str::random(48);
        $invitation->update([
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(Invitation::VALID_DAYS),
        ]);

        $link = route('invitations.show', $token);

        if ($invitation->email) {
            Notification::route('mail', $invitation->email)->notify(new InvitationNotification($invitation, $link));
        }

        return $link;
    }
}
