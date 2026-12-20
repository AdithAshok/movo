{{-- Duties card on a booking: who drives which vehicle, and the assignment form once the booking is confirmed. --}}
@php
    $timezone = app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone;
    $local = fn ($value) => $value->copy()->timezone($timezone)->format('Y-m-d\TH:i');
    $warnings = $errors->get('warnings');
@endphp
<x-card title="Vehicles and drivers" flush class="mb-4">
    @if ($booking->duties->isEmpty())
        <p class="text-body-secondary p-3 mb-0">{{ $booking->status->value === 'confirmed' ? 'No vehicle assigned yet.' : 'Assign a vehicle once the booking is confirmed.' }}</p>
    @else
        <ul class="list-group list-group-flush">
            @foreach ($booking->duties as $duty)
                <li class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <a href="{{ route('duties.show', $duty) }}" class="fw-medium">{{ $duty->number }}</a>
                        <span class="text-body-secondary">· {{ $duty->vehicle->displayRegistration() }} · {{ $duty->driver->name }}</span>
                        <div class="small text-body-secondary">{{ $duty->planned_start_at->copy()->timezone($timezone)->format('d M H:i') }} – {{ $duty->planned_end_at->copy()->timezone($timezone)->format('d M H:i') }}</div>
                    </div>
                    <x-status :tone="$duty->status->tone()" :icon="$duty->status->icon()">{{ $duty->status->label() }}</x-status>
                </li>
            @endforeach
        </ul>
    @endif

    @can('duties.manage')
        @if ($booking->status->value === 'confirmed')
            @if (\App\Domain\Telemetry\Maps::enabled() && auth()->user()->can('gps.view'))
                <div class="border-top p-3" id="nearest">
                    @if (($nearest ?? null) === null)
                        <x-button variant="secondary" size="sm" icon="locate-fixed" :href="route('bookings.show', [$booking, 'nearest' => 1]).'#nearest'">Find the nearest vehicles to the pickup</x-button>
                    @else
                        <h3 class="h6 fw-bold mb-2">Nearest to {{ $booking->pickup_location }}</h3>
                        @forelse ($nearest as $row)
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 py-1 border-bottom">
                                <span>
                                    <span class="fw-medium">{{ $row['vehicle']->displayRegistration() }}</span>
                                    <span class="small text-body-secondary">· seen {{ $row['seen']->diffForHumans() }}</span>
                                </span>
                                <span class="d-flex align-items-center gap-2">
                                    <span class="num small">{{ $row['minutes'] !== null ? number_format($row['km'], 1).' km · '.\App\Domain\Telemetry\Track::duration($row['minutes']).' away' : 'No route found' }}</span>
                                    @if ($row['clash'])<x-status tone="warning" icon="calendar-x">On {{ $row['clash']->number }}</x-status>@else<x-status tone="success" icon="circle-check">Free</x-status>@endif
                                </span>
                            </div>
                        @empty
                            <p class="text-body-secondary mb-0">No vehicle with a GPS tracker has a position yet.</p>
                        @endforelse
                        <p class="small text-body-secondary mt-2 mb-0">Driving distance and time from where each vehicle is now, by Google, with today's traffic.</p>
                    @endif
                </div>
            @endif
            <form method="POST" action="{{ route('duties.store', $booking) }}" class="border-top p-3" novalidate>
                @csrf
                <h3 class="h4">Assign a vehicle and driver</h3>
                @if ($errors->has('assignment'))
                    <div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach ($errors->get('assignment') as $message)<li>{{ $message }}</li>@endforeach</ul></div>
                @endif
                @if ($warnings)
                    <div class="alert alert-warning" role="alert">
                        <p class="fw-semibold mb-1">Check before assigning:</p>
                        <ul class="mb-2">@foreach ($warnings as $message)<li>{{ $message }}</li>@endforeach</ul>
                        <x-checkbox name="confirm" label="I know about this. Assign anyway." />
                    </div>
                @endif
                <div class="row">
                    <div class="col-md-6">
                        <x-input name="vehicle_id" label="Vehicle" type="select" required>
                            <option value="">Choose…</option>
                            @foreach ($vehicles as $vehicle)
                                <option value="{{ $vehicle->id }}" @selected((string) old('vehicle_id') === (string) $vehicle->id)>{{ $vehicle->displayRegistration() }} · {{ $vehicle->title() }} ({{ $vehicle->seating_capacity }}+D)</option>
                            @endforeach
                        </x-input>
                    </div>
                    <div class="col-md-6" x-data="{ outside: @js(old('driver_id') === 'outside') }">
                        <x-input name="driver_id" label="Driver" type="select" required x-on:change="outside = $event.target.value === 'outside'">
                            <option value="">Choose…</option>
                            @foreach ($drivers as $driver)
                                <option value="{{ $driver->id }}" @selected((string) old('driver_id') === (string) $driver->id)>{{ $driver->name }}</option>
                            @endforeach
                            <option value="outside" @selected(old('driver_id') === 'outside')>Another operator's driver…</option>
                        </x-input>
                        {{-- Hire-out: the vehicle goes with the other operator's driver. No app, no pay from us; the office starts and ends the trip. --}}
                        <div x-show="outside" @if (old('driver_id') !== 'outside') x-cloak @endif class="border rounded p-2 mb-3">
                            <x-input name="outside_operator" label="Operator" help="The tour operator the vehicle goes to." />
                            <x-input name="outside_name" label="Their driver's name" />
                            <x-input name="outside_phone" label="Their driver's mobile" inputmode="tel" />
                        </div>
                    </div>
                    <div class="col-md-6"><x-input name="planned_start_at" label="From" type="datetime-local" required :value="old('planned_start_at', $local($booking->pickup_at))" /></div>
                    <div class="col-md-6"><x-input name="planned_end_at" label="To" type="datetime-local" required :value="old('planned_end_at', $local($booking->return_at))" help="Change for part of the trip, e.g. a second driver." /></div>
                    <div class="col-md-6"><x-input name="driver_pay" label="Driver pay for this trip" prefix="₹" inputmode="decimal" class="num" help="Owed to our driver when the duty is completed. Not for another operator's driver." /></div>
                </div>
                <x-button type="submit" icon="user">Assign</x-button>
            </form>
        @endif
    @endcan
</x-card>
