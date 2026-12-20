<x-layouts::app title="Team">
    <x-page-header title="Team">
        <x-slot:description>People who can use MOVO for {{ app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->name }}.</x-slot:description>
        @can('users.manage')
            <x-slot:actions><x-button icon="plus" data-bs-toggle="modal" data-bs-target="#invite">Invite member</x-button></x-slot:actions>
        @endcan
    </x-page-header>

    <x-session-status class="mb-4" />
    <x-error-summary class="mb-4" />
    @if ($errors->has('member'))<div class="alert alert-danger" role="alert">{{ $errors->first('member') }}</div>@endif

    @include('partials.invite-link')

    <x-card title="Members" flush class="mb-4">
        <div class="table-responsive">
            <table class="table align-middle">
                <thead><tr><th scope="col">Name</th><th scope="col">Role</th><th scope="col">Branch</th><th scope="col">Status</th>@can('users.manage')<th scope="col"><span class="visually-hidden">Actions</span></th>@endcan</tr></thead>
                <tbody>
                    @foreach ($members as $member)
                        <tr>
                            <td>
                                <div class="fw-medium">{{ $member->name }} @if ($member->is(auth()->user()))<span class="text-body-secondary small">(you)</span>@endif</div>
                                <div class="small text-body-secondary">{{ $member->email ?? $member->phone }}</div>
                            </td>
                            <td>{{ $member->roles->first()?->label() ?? '—' }}</td>
                            <td>{{ $branches->firstWhere('id', $member->pivot->branch_id)?->name ?? 'All branches' }}</td>
                            <td>
                                @if ($member->pivot->status === 'active')
                                    <x-status tone="success" icon="circle-check">Active</x-status>
                                @else
                                    <x-status icon="pause">Deactivated</x-status>
                                @endif
                            </td>
                            @can('users.manage')
                                <td class="text-end"><x-button variant="ghost" size="sm" :href="route('team.edit', $member)">Edit<span class="visually-hidden"> {{ $member->name }}</span></x-button></td>
                            @endcan
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-card>

    @if ($invitations->isNotEmpty())
        <x-card title="Pending invitations" flush>
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead><tr><th scope="col">Name</th><th scope="col">Role</th><th scope="col">Expires</th>@can('users.manage')<th scope="col"><span class="visually-hidden">Actions</span></th>@endcan</tr></thead>
                    <tbody>
                        @foreach ($invitations as $invitation)
                            <tr>
                                <td><div class="fw-medium">{{ $invitation->name }}</div><div class="small text-body-secondary">{{ $invitation->email ?? $invitation->phone }}</div></td>
                                <td>{{ $invitation->role->label() }}</td>
                                <td>
                                    @if ($invitation->isExpired())
                                        <x-status tone="warning" icon="clock">Expired</x-status>
                                    @else
                                        {{ $invitation->expires_at->timezone(app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone)->format('d M Y') }}
                                    @endif
                                </td>
                                @can('users.manage')
                                    <td class="text-end text-nowrap">
                                        <form method="POST" action="{{ route('team.invitations.renew', $invitation) }}" class="d-inline">@csrf<x-button type="submit" variant="ghost" size="sm">New link</x-button></form>
                                        <form method="POST" action="{{ route('team.invitations.revoke', $invitation) }}" class="d-inline">@csrf @method('DELETE')<x-button type="submit" variant="ghost" size="sm">Cancel</x-button></form>
                                    </td>
                                @endcan
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>
    @endif

    @can('users.manage')
        <x-modal id="invite" title="Invite a member">
            <form method="POST" action="{{ route('team.invite') }}" id="invite-form" novalidate>
                @csrf
                <x-input name="name" label="Name" required />
                <x-input name="email" label="Email" type="email" help="Or leave empty and give a mobile number." />
                <x-input name="phone" label="Mobile number" type="tel" inputmode="tel" help="Drivers can sign in with just their mobile number." />
                <x-input name="role_id" label="Role" type="select" required>
                    @foreach ($roles as $role)
                        <option value="{{ $role->id }}" @selected((string) old('role_id') === (string) $role->id)>{{ $role->label() }}</option>
                    @endforeach
                </x-input>
                @if ($branches->count() > 1)
                    <x-input name="branch_id" label="Branch" type="select">
                        <option value="">All branches</option>
                        @foreach ($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach
                    </x-input>
                @endif
            </form>
            <x-slot:footer>
                <x-button variant="secondary" data-bs-dismiss="modal">Cancel</x-button>
                <x-button type="submit" form="invite-form">Create invitation</x-button>
            </x-slot:footer>
        </x-modal>
        {{-- Reopen the dialog when the invite form came back with errors. --}}
        @if ($errors->hasAny(['name', 'email', 'phone', 'role_id', 'branch_id']))
            <script type="module">bootstrap.Modal.getOrCreateInstance(document.getElementById('invite')).show();</script>
        @endif
    @endcan
</x-layouts::app>
