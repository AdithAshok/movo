<x-layouts::app :title="$member->name">
    <x-page-header :title="$member->name">
        <x-slot:description>{{ $member->email ?? $member->phone }}</x-slot:description>
    </x-page-header>

    @if ($errors->has('member'))<div class="alert alert-danger" role="alert">{{ $errors->first('member') }}</div>@endif

    <div class="row g-4">
        <div class="col-lg-6">
            <x-card title="Role and branch">
                <form method="POST" action="{{ route('team.update', $member) }}" novalidate>
                    @csrf
                    @method('PUT')
                    <x-input name="role_id" label="Role" type="select" required>
                        @foreach ($roles as $role)
                            <option value="{{ $role->id }}" @selected((string) old('role_id', $currentRole?->id) === (string) $role->id)>{{ $role->label() }}</option>
                        @endforeach
                    </x-input>
                    @if ($branches->count() > 1)
                        <x-input name="branch_id" label="Branch" type="select" help="Limit this person to one branch, or allow all.">
                            <option value="">All branches</option>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}" @selected((string) old('branch_id', $membership->branch_id) === (string) $branch->id)>{{ $branch->name }}</option>
                            @endforeach
                        </x-input>
                    @endif
                    <div class="d-flex gap-2">
                        <x-button type="submit">Save</x-button>
                        <x-button variant="secondary" :href="route('team.index')">Cancel</x-button>
                    </div>
                </form>
            </x-card>
        </div>

        <div class="col-lg-6">
            <x-card title="Access">
                @if ($membership->status === 'active')
                    <p class="text-body-secondary">Deactivating signs {{ $member->name }} out of this business at once. Their history stays.</p>
                    <x-button variant="danger" data-bs-toggle="modal" data-bs-target="#deactivate">Deactivate</x-button>
                    <x-modal id="deactivate" title="Deactivate {{ $member->name }}?">
                        They lose access to this business immediately. You can reactivate them later.
                        <x-slot:footer>
                            <x-button variant="secondary" data-bs-dismiss="modal">Keep access</x-button>
                            <form method="POST" action="{{ route('team.deactivate', $member) }}">@csrf<x-button type="submit" variant="danger">Deactivate</x-button></form>
                        </x-slot:footer>
                    </x-modal>
                @else
                    <p class="text-body-secondary">{{ $member->name }} cannot access this business.</p>
                    <form method="POST" action="{{ route('team.reactivate', $member) }}">@csrf<x-button type="submit" variant="secondary">Reactivate</x-button></form>
                @endif
            </x-card>
        </div>

        @can('activity.view')
            <div class="col-12">
                <x-card title="History"><x-audit-trail :subject="$member" /></x-card>
            </div>
        @endcan
    </div>
</x-layouts::app>
