<?php

namespace App\Domain\Identity\Http;

use App\Domain\Identity\Actions\InviteMember;
use App\Domain\Identity\Actions\ManageMember;
use App\Domain\Identity\Models\Invitation;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Phone;
use App\Domain\Identity\Roles;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Branch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TeamController
{
    public function __construct(private CurrentOrganization $current) {}

    public function index(): View
    {
        $organization = $this->current->get();

        return view('settings.team', [
            'members' => $organization->users()->with('roles')->orderBy('name')->get(),
            'invitations' => Invitation::pending()->with('role')->latest()->get(),
            'roles' => $this->assignableRoles(),
            'branches' => Branch::whereNull('archived_at')->orderBy('name')->get(),
        ]);
    }

    public function invite(Request $request, InviteMember $invite): RedirectResponse
    {
        $phone = Phone::normalize($request->input('phone'));
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', 'required_without:phone'],
            'phone' => ['nullable', 'string', 'required_without:email', function ($attribute, $value, $fail) use ($phone) {
                if ($phone === null) {
                    $fail('Enter a 10-digit Indian mobile number.');
                }
            }],
            ...$this->roleAndBranchRules($request),
        ], ['required_without' => 'Enter an email or a mobile number.']);

        $data['email'] = isset($data['email']) ? Str::lower($data['email']) : null;
        $data['phone'] = $phone;

        $alreadyMember = $this->current->get()->users()->wherePivot('status', 'active')
            ->where(fn ($q) => $q->when($data['email'], fn ($q) => $q->orWhere('email', $data['email']))
                ->when($data['phone'], fn ($q) => $q->orWhere('phone', $data['phone'])))
            ->exists();
        if ($alreadyMember) {
            throw ValidationException::withMessages(['email' => 'This person is already a member.']);
        }

        $link = $invite->handle([...$data, 'branch_id' => $data['branch_id'] ?? null], $request->user());

        return to_route('team.index')->with('invite_link', ['link' => $link, 'name' => $data['name'], 'phone' => $phone, 'emailed' => (bool) $data['email']]);
    }

    public function renewInvitation(Invitation $invitation, InviteMember $invite): RedirectResponse
    {
        $link = $invite->renew($invitation);

        return to_route('team.index')->with('invite_link', ['link' => $link, 'name' => $invitation->name, 'phone' => $invitation->phone, 'emailed' => (bool) $invitation->email]);
    }

    public function revokeInvitation(Invitation $invitation): RedirectResponse
    {
        $invitation->delete();

        return to_route('team.index')->with('status', "Invitation for {$invitation->name} cancelled.");
    }

    public function edit(User $member): View
    {
        $membership = $this->membership($member);

        return view('settings.member', [
            'member' => $member,
            'membership' => $membership,
            'roles' => $this->assignableRoles(),
            'currentRole' => $member->roles->first(),
            'branches' => Branch::whereNull('archived_at')->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, User $member, ManageMember $manage): RedirectResponse
    {
        $this->membership($member);
        $data = $request->validate($this->roleAndBranchRules($request));

        $role = Role::where('organization_id', $this->current->id())->findOrFail($data['role_id']);
        $manage->update($member, $role, $data['branch_id'] ?? null, $request->user());

        return to_route('team.index')->with('status', "{$member->name} updated.");
    }

    public function deactivate(Request $request, User $member, ManageMember $manage): RedirectResponse
    {
        $this->membership($member);
        $manage->deactivate($member, $request->user());

        return to_route('team.index')->with('status', "{$member->name} can no longer access this business.");
    }

    public function reactivate(User $member, ManageMember $manage): RedirectResponse
    {
        $this->membership($member);
        $manage->reactivate($member);

        return to_route('team.index')->with('status', "{$member->name} has access again.");
    }

    /** The member's pivot row in the current organisation; 404 for anyone else. */
    private function membership(User $member): object
    {
        $found = $this->current->get()->users()->whereKey($member->id)->first();
        abort_if($found === null, 404);

        return $found->pivot;
    }

    /** @return array<string, array<int, mixed>> */
    private function roleAndBranchRules(Request $request): array
    {
        return [
            'role_id' => ['required', Rule::in($this->assignableRoles()->pluck('id'))],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('organization_id', $this->current->id())],
        ];
    }

    /**
     * Roles of the current organisation the signed-in user may hand out.
     * Only an Owner can make someone else an Owner.
     *
     * @return Collection<int, Role>
     */
    private function assignableRoles(): Collection
    {
        return Role::where('organization_id', $this->current->id())
            ->when(! request()->user()->hasRole(Roles::ownerName()), fn ($q) => $q->where('name', '!=', Roles::ownerName()))
            ->orderBy('name')->get();
    }
}
