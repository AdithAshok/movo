@php
    $rows = $schedules->mapWithKeys(fn ($s) => [$s->id => [
        'label' => $s->label, 'every_km' => $s->every_km, 'every_months' => $s->every_months,
        'last_done_on' => $s->last_done_on?->toDateString(), 'last_done_km' => $s->last_done_km, 'is_active' => $s->is_active,
    ]])->all() + ['new' => ['label' => '', 'every_km' => null, 'every_months' => null, 'last_done_on' => null, 'last_done_km' => null, 'is_active' => true]];
    $rows = old('items', $rows);
    $field = fn ($key, $name) => "items[{$key}][{$name}]";
    $error = fn ($key, $name) => $errors->first("items.{$key}.{$name}");
@endphp

<x-layouts::app :title="'Service schedule: '.$vehicle->displayRegistration()">
    <x-page-header :title="'Service schedule: '.$vehicle->displayRegistration()" />
    <x-session-status class="mb-4" />
    <x-error-summary class="mb-4" />

    @if ($schedules->isEmpty())
        <form method="POST" action="{{ route('maintenance.defaults', $vehicle) }}" class="mb-4">
            @csrf
            <x-button type="submit" icon="list-plus">Add service, tyres, battery and AC service</x-button>
        </form>
    @endif

    <form method="POST" action="{{ route('maintenance.schedules.update', $vehicle) }}" novalidate>
        @csrf @method('PUT')
        <x-card flush class="mb-3">
            <div class="table-responsive">
                <table class="table mb-0 align-top">
                    <thead>
                        <tr><th scope="col">Item</th><th scope="col">Every km</th><th scope="col">Every months</th><th scope="col">Last done on</th><th scope="col">At km</th><th scope="col">Track</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $key => $row)
                            <tr>
                                @foreach (['label' => ['text', 'Item name'], 'every_km' => ['text', 'Every km'], 'every_months' => ['text', 'Every months'], 'last_done_on' => ['date', 'Last done on'], 'last_done_km' => ['text', 'At km']] as $name => [$type, $label])
                                    <td>
                                        <input type="{{ $type }}" name="{{ $field($key, $name) }}" value="{{ $row[$name] }}" aria-label="{{ $label }}{{ $key === 'new' ? ' (new item)' : ': '.($row['label'] ?? '') }}"
                                            @if (in_array($name, ['every_km', 'every_months', 'last_done_km'], true)) inputmode="numeric" @endif
                                            @class(['form-control', 'num' => $name !== 'label', 'is-invalid' => $error($key, $name)]) @if ($key === 'new' && $name === 'label') placeholder="Add an item, e.g. Wheel alignment" @endif>
                                        @if ($error($key, $name))<div class="invalid-feedback">{{ $error($key, $name) }}</div>@endif
                                    </td>
                                @endforeach
                                <td>
                                    <input type="hidden" name="{{ $field($key, 'is_active') }}" value="0">
                                    <input type="checkbox" class="form-check-input mt-2" name="{{ $field($key, 'is_active') }}" value="1" @checked($row['is_active'] ?? false) aria-label="Track {{ $row['label'] ?: 'new item' }}">
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>
        <p class="small text-body-secondary">Due at whichever comes first. Enter when each item was last done so MOVO can remind you; recording a service later updates these for you.</p>
        <div class="d-flex gap-2">
            <x-button type="submit">Save schedule</x-button>
            <x-button variant="secondary" :href="route('vehicles.show', $vehicle)">Cancel</x-button>
        </div>
    </form>
</x-layouts::app>
