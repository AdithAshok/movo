<?php

namespace App\Domain\Identity\Http;

use App\Domain\Identity\Actions\AcceptInvitation;
use App\Domain\Identity\Actions\PasswordValidationRules;
use App\Domain\Identity\Models\Invitation;
use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\Http\SetCurrentOrganization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Public page behind the one-time invitation link. */
class InvitationController
{
    use PasswordValidationRules;

    public function show(Request $request, string $token): View
    {
        $invitation = Invitation::findPendingByToken($token);
        if (! $invitation) {
            return view('invitations.invalid');
        }

        $request->session()->put('url.intended', $request->fullUrl());  // come back here after signing in

        return view('invitations.show', [
            'invitation' => $invitation,
            'organization' => $invitation->organization()->first(),
            'existing' => $this->existingAccount($invitation),
            'token' => $token,
        ]);
    }

    public function accept(Request $request, string $token, AcceptInvitation $accept): RedirectResponse|View
    {
        $invitation = Invitation::findPendingByToken($token);
        if (! $invitation) {
            return view('invitations.invalid');
        }

        $existing = $this->existingAccount($invitation);
        $user = $request->user();

        if ($existing && ! $existing->is($user)) {
            abort(403, 'Sign in as the invited person to accept this invitation.');
        }

        if (! $existing) {
            if ($user) {
                abort(403, 'Sign out first: this invitation creates a new account.');
            }
            $request->validate(['password' => $this->passwordRules()]);
        }

        $user = $accept->handle($invitation, $existing, $request->only('password'));

        if (! $request->user()) {
            Auth::login($user);
            $request->session()->regenerate();
        }
        $request->session()->put(SetCurrentOrganization::SESSION_KEY, $invitation->organization_id);
        $request->session()->forget('url.intended');

        return redirect('/');
    }

    private function existingAccount(Invitation $invitation): ?User
    {
        return User::query()
            ->where(fn ($q) => $q->when($invitation->email, fn ($q) => $q->orWhere('email', $invitation->email))
                ->when($invitation->phone, fn ($q) => $q->orWhere('phone', $invitation->phone)))
            ->first();
    }
}
