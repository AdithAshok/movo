<x-layouts::app title="Roles">
    <x-page-header title="Roles">
        <x-slot:description>What each role can see and do. Owner always has full access.</x-slot:description>
    </x-page-header>

    <x-session-status class="mb-4" />
    @if ($errors->has('role'))<div class="alert alert-danger" role="alert">{{ $errors->first('role') }}</div>@endif

    <div class="row g-4">
        <div class="col-lg-8">
            <x-card flush>
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead><tr><th scope="col">Role</th><th scope="col" class="text-end">Members</th><th scope="col" class="text-end">Permissions</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($roles as $role)
                                <tr>
                                    <td class="fw-medium">{{ $role->label() }}</td>
                                    <td class="num">{{ $role->users_count }}</td>
                                    <td class="num">{{ $role->name === \App\Domain\Identity\Roles::ownerName() ? 'All' : $role->permissions_count }}</td>
                                    <td class="text-end">
                                        @if ($role->name === \App\Domain\Identity\Roles::ownerName())
                                            <span class="small text-body-secondary">Locked</span>
                                        @else
                                            <x-button variant="ghost" size="sm" :href="route('roles.edit', $role)">Edit<span class="visually-hidden"> {{ $role->name }}</span></x-button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-card>
        </div>
        <div class="col-lg-4">
            <x-card title="New role">
                <form method="POST" action="{{ route('roles.store') }}" novalidate>
                    @csrf
                    <x-input name="name" label="Role name" required help="For example: Office Staff." />
                    <x-button type="submit">Create role</x-button>
                </form>
            </x-card>
        </div>
    </div>
</x-layouts::app>
