@php
    use Illuminate\Support\MessageBag;
    use Illuminate\Support\Number;

    $colours = [
        ['Primary (fill, link, focus)', '--movo-primary-fill', 'White text 7.1:1 · dark fill 5.05:1'],
        ['Primary subtle', '--movo-primary-subtle', 'Text on it 7.8:1'],
        ['Accent teal (graphics)', '--movo-accent', '3.7:1 graphic'],
        ['Text', '--movo-text', '17.2:1'],
        ['Text secondary', '--movo-text-2', '7.7:1'],
        ['Text tertiary', '--movo-text-3', '5.2:1'],
        ['Input border', '--movo-border-input', '3.3:1 (control boundary)'],
        ['Divider', '--movo-border', 'Decorative only'],
        ['Surface', '--movo-surface', 'Cards, menus, dialogs'],
        ['Background', '--movo-bg', 'Page'],
        ['Success', '--movo-success', 'On its tint 5.1:1'],
        ['Warning', '--movo-warning', 'On its tint 5.2:1'],
        ['Danger', '--movo-danger', 'On its tint 4.8:1'],
        ['Info', '--movo-info', 'On its tint 5.1:1'],
    ];
    $statuses = [
        'Vehicle' => [['Available', 'success', 'circle-check'], ['Booked', 'info', 'calendar'], ['On trip', 'primary', 'navigation'], ['In maintenance', 'warning', 'wrench'], ['Inactive', 'neutral', 'pause'], ['Sold', 'neutral', 'archive']],
        'Duty' => [['Scheduled', 'neutral', 'calendar'], ['Assigned', 'info', 'user'], ['Accepted', 'info', 'circle-check'], ['In progress', 'primary', 'navigation'], ['Completed', 'success', 'circle-check'], ['Closed', 'neutral', 'archive'], ['Cancelled', 'danger', 'circle-x']],
        'Invoice' => [['Draft', 'neutral', 'file-text'], ['Issued', 'info', 'file-text'], ['Part-paid', 'warning', 'clock'], ['Paid', 'success', 'circle-check'], ['Overdue', 'danger', 'circle-alert'], ['Cancelled', 'neutral', 'circle-x']],
        'Document' => [['Valid', 'success', 'circle-check'], ['Expiring', 'warning', 'clock'], ['Expired', 'danger', 'circle-alert'], ['Missing', 'danger', 'file-warning'], ['Unverified', 'neutral', 'info']],
        'Tracking' => [['Moving', 'success', 'navigation'], ['Idle', 'warning', 'clock'], ['Parked', 'neutral', 'pause'], ['Stale', 'warning', 'triangle-alert'], ['Offline', 'danger', 'circle-x'], ['No device', 'neutral', 'info']],
    ];
    $rows = [
        ['KL07AB1234', 'Tata Winger 9+D', 'Available', 'success', 'circle-check', 48213, 182500.5],
        ['KL07CD5678', 'Toyota Innova Crysta', 'On trip', 'primary', 'navigation', 126904, 1245000],
        ['KL39EF9012', 'Force Traveller 17+D', 'In maintenance', 'warning', 'wrench', 210377, 98000.75],
    ];
    $demoErrors = new MessageBag(['registration_no' => ['Enter the registration number.'], 'amount' => ['Amount must be more than ₹0.']]);
@endphp

<x-layouts::app title="Styleguide">
    <x-page-header title="Styleguide">
        <x-slot:description>Every MOVO token and component in one place. Check it in light and dark, at 360 px and 1280 px.</x-slot:description>
    </x-page-header>

    <div class="d-grid gap-4">
        <x-card title="Brand">
            <div class="d-flex flex-wrap align-items-center gap-5">
                <x-logo height="32" />
                <x-logo mark height="48" />
                <x-logo mark height="24" />
                <x-logo mark height="16" />
                <img src="/apple-touch-icon.png" width="64" height="64" alt="MOVO app icon">
                <img src="/favicon.svg" width="32" height="32" alt="MOVO favicon">
            </div>
        </x-card>

        <x-card title="Colour tokens" flush>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th scope="col">Token</th><th scope="col">Swatch</th><th scope="col">Use / contrast (light theme)</th></tr></thead>
                    <tbody>
                        @foreach ($colours as [$label, $var, $note])
                            <tr>
                                <td>{{ $label }}<div class="small text-body-tertiary"><code>{{ $var }}</code></div></td>
                                <td><span class="d-inline-block rounded border" style="width: 48px; height: 24px; background: var({{ $var }})"></span></td>
                                <td class="text-body-secondary">{{ $note }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>

        <x-card title="Typography (Inter)">
            <p class="h1">KPI / H1 24 · 600</p>
            <p class="h2">Page title 20 · 600</p>
            <p class="h3">Section 18 · 600</p>
            <p class="h4">Card title 16 · 600</p>
            <p>Body 14 · 400 — Pickup at Kochi airport, 06:30. Return via Munnar, two nights.</p>
            <p class="text-body-secondary">Secondary 14 — helper and meta text.</p>
            <p class="small mb-0">Caption 12 · Tabular numbers: <span class="num">₹1,23,456.00 · 48,213 km</span></p>
        </x-card>

        <x-card title="Buttons">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                <x-button icon="plus">New booking</x-button>
                <x-button variant="secondary">Cancel</x-button>
                <x-button variant="ghost">More</x-button>
                <x-button variant="danger" icon="circle-x">Cancel trip</x-button>
                <x-button disabled>Disabled</x-button>
                <x-button variant="ghost" icon="settings" aria-label="Settings" />
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <x-button size="sm">Small 32</x-button>
                <x-button>Default 36</x-button>
                <x-button size="lg">Large 44</x-button>
            </div>
        </x-card>

        <x-card title="Forms">
            <x-error-summary :bag="$demoErrors" />
            <div class="row">
                <div class="col-md-6">
                    <x-input name="registration_no" label="Registration number" required help="As on the RC, e.g. KL 07 AB 1234." :error="$demoErrors->first('registration_no')" />
                    <x-input name="amount" label="Amount" prefix="₹" inputmode="decimal" class="text-end num" :error="$demoErrors->first('amount')" />
                    <x-input name="trip_date" label="Trip date" type="date" />
                </div>
                <div class="col-md-6">
                    <x-input name="category" label="Vehicle category" type="select">
                        <option value="">Choose…</option>
                        <option>Van (9–12 seats)</option>
                        <option>SUV / MUV</option>
                        <option>Mini bus</option>
                    </x-input>
                    <x-input name="notes" label="Notes" type="textarea" help="Visible to managers only." />
                    <x-checkbox name="ac" label="Air-conditioned" checked />
                    <x-checkbox name="active" label="Active" switch checked help="Inactive vehicles cannot be assigned." />
                    <fieldset class="mb-3">
                        <legend class="form-label fs-6">Fuel type</legend>
                        @foreach (['Diesel', 'Petrol', 'CNG', 'Electric'] as $fuel)
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="fuel" id="fuel-{{ $loop->index }}" @checked($loop->first)>
                                <label class="form-check-label" for="fuel-{{ $loop->index }}">{{ $fuel }}</label>
                            </div>
                        @endforeach
                    </fieldset>
                </div>
            </div>
        </x-card>

        <x-card title="Status vocabulary">
            @foreach ($statuses as $group => $items)
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <span class="small text-body-secondary" style="width: 80px">{{ $group }}</span>
                    @foreach ($items as [$label, $tone, $icon])
                        <x-status :tone="$tone" :icon="$icon">{{ $label }}</x-status>
                    @endforeach
                </div>
            @endforeach
        </x-card>

        <x-card title="Table" flush>
            <x-slot:actions><x-button variant="secondary" size="sm" icon="search">Filter</x-button></x-slot:actions>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead><tr><th scope="col">Vehicle</th><th scope="col">Model</th><th scope="col">Status</th><th scope="col" class="text-end">Odometer</th><th scope="col" class="text-end">Revenue (FY)</th></tr></thead>
                    <tbody>
                        @foreach ($rows as [$reg, $model, $label, $tone, $icon, $km, $revenue])
                            <tr>
                                <td class="fw-medium">{{ $reg }}</td>
                                <td>{{ $model }}</td>
                                <td><x-status :tone="$tone" :icon="$icon">{{ $label }}</x-status></td>
                                <td class="num">{{ Number::format($km, locale: 'en_IN') }} km</td>
                                <td class="num">{{ Number::currency($revenue, in: 'INR', locale: 'en_IN') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>

        <div class="row g-4">
            <div class="col-md-6">
                <x-card title="Empty state">
                    <x-empty-state title="No vehicles yet" icon="truck">
                        Add your first vehicle to track its documents and trips.
                        <x-slot:action><x-button icon="plus">Add vehicle</x-button></x-slot:action>
                    </x-empty-state>
                </x-card>
            </div>
            <div class="col-md-6">
                <x-card title="Loading, alerts, overlays">
                    <div class="placeholder-glow mb-3" aria-hidden="true">
                        <span class="placeholder col-7"></span> <span class="placeholder col-4"></span> <span class="placeholder col-6"></span>
                    </div>
                    <div class="alert alert-warning d-flex gap-2" role="status"><x-icon name="triangle-alert" /> Insurance for KL07AB1234 expires in 7 days.</div>
                    <div class="d-flex flex-wrap gap-2">
                        <x-button variant="secondary" data-bs-toggle="modal" data-bs-target="#demo-modal">Open dialog</x-button>
                        <x-button variant="secondary" data-bs-toggle="offcanvas" data-bs-target="#demo-drawer">Open drawer</x-button>
                        <x-button variant="secondary" onclick="movoToast('Vehicle saved')">Show toast</x-button>
                        <div class="dropdown">
                            <x-button variant="secondary" data-bs-toggle="dropdown" aria-expanded="false">Menu</x-button>
                            <ul class="dropdown-menu">
                                <li><a class="dropdown-item" href="#">Edit</a></li>
                                <li><a class="dropdown-item" href="#">Duplicate</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item text-danger" href="#">Archive</a></li>
                            </ul>
                        </div>
                    </div>
                </x-card>
            </div>
        </div>

        <x-card title="Tabs">
            <ul class="nav nav-tabs mb-3" role="tablist">
                @foreach (['Overview', 'Duties', 'Money', 'Documents', 'Activity'] as $tab)
                    <li class="nav-item" role="presentation">
                        <button @class(['nav-link', 'active' => $loop->first]) data-bs-toggle="tab" data-bs-target="#tab-{{ $loop->index }}" type="button" role="tab" aria-controls="tab-{{ $loop->index }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $tab }}</button>
                    </li>
                @endforeach
            </ul>
            <div class="tab-content">
                @foreach (['Overview', 'Duties', 'Money', 'Documents', 'Activity'] as $tab)
                    <div @class(['tab-pane', 'show active' => $loop->first]) id="tab-{{ $loop->index }}" role="tabpanel" tabindex="0">{{ $tab }} content of a record page.</div>
                @endforeach
            </div>
        </x-card>
    </div>

    <x-modal id="demo-modal" title="Cancel this trip?">
        The driver will be notified. Payments already received stay on the booking.
        <x-slot:footer>
            <x-button variant="secondary" data-bs-dismiss="modal">Keep trip</x-button>
            <x-button variant="danger">Cancel trip</x-button>
        </x-slot:footer>
    </x-modal>

    <x-drawer id="demo-drawer" title="KL07AB1234">
        <x-input name="drawer_odometer" label="Odometer (km)" type="number" inputmode="numeric" />
        <x-slot:footer>
            <x-button variant="secondary" data-bs-dismiss="offcanvas">Close</x-button>
            <x-button>Save</x-button>
        </x-slot:footer>
    </x-drawer>
</x-layouts::app>
