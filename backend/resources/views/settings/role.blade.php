<x-layouts::app :title="'Role: '.$role->name">
    <x-page-header :title="$role->name">
        <x-slot:description>Tick what people with this role can do.</x-slot:description>
    </x-page-header>

    <form method="POST" action="{{ route('roles.update', $role) }}" novalidate>
        @csrf
        @method('PUT')
        <x-card class="mb-4">
            <div style="max-width: 360px"><x-input name="name" label="Role name" :value="$role->name" required /></div>

            @foreach (config('permissions.groups') as $group => $permissions)
                <fieldset class="mb-3">
                    <legend class="h4 mb-2">{{ $group }}</legend>
                    @foreach ($permissions as $name => $label)
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $name }}" id="perm-{{ $name }}" @checked(in_array($name, old('permissions', $granted), true))>
                            <label class="form-check-label" for="perm-{{ $name }}">{{ $label }}</label>
                        </div>
                    @endforeach
                </fieldset>
            @endforeach
        </x-card>

        <div class="d-flex flex-wrap gap-2">
            <x-button type="submit">Save role</x-button>
            <x-button variant="secondary" :href="route('roles.index')">Cancel</x-button>
            <x-button variant="ghost" class="ms-auto text-danger" type="submit" form="delete-role">Delete role</x-button>
        </div>
    </form>
    <form method="POST" action="{{ route('roles.destroy', $role) }}" id="delete-role" onsubmit="return confirm('Delete this role?')">
        @csrf
        @method('DELETE')
    </form>

    @can('activity.view')
        <x-card title="History" class="mt-4"><x-audit-trail :subject="$role" /></x-card>
    @endcan
</x-layouts::app>
