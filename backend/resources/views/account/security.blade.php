@php
    $user = auth()->user();
    $eventTones = ['login' => ['success', 'Signed in'], 'logout' => ['neutral', 'Signed out'], 'failed' => ['danger', 'Wrong password'], 'lockout' => ['warning', 'Locked out']];
    $showCodes = in_array(session('status'), ['two-factor-authentication-confirmed', 'recovery-codes-generated'], true);
@endphp

<x-layouts::app title="Account & security">
    @php $myDriver = \App\Domain\People\Models\Driver::where('user_id', auth()->id())->whereNull('archived_at')->first(); @endphp
    @if ($myDriver)
        <a href="{{ route('my.location') }}" class="m-card mb-4 flex-row align-items-center justify-content-between">
            <span><span class="d-block fw-bold">Location sharing on duty</span><span class="m-sub d-block mt-0">What is shared, and how to stop it</span></span>
            @if (\App\Domain\Telemetry\PhoneTracking::hasConsent($myDriver))<span class="m-pill bg-success-subtle text-success-emphasis">On</span>@else<span class="m-pill bg-body-tertiary text-body-secondary">Off</span>@endif
        </a>
    @endif
    <x-page-header title="Account & security">
        <x-slot:description>{{ $user->name }} · {{ $user->email ?? $user->phone }}</x-slot:description>
    </x-page-header>

    <x-session-status class="mb-4" />

    <div class="row g-4">
        <div class="col-lg-6">
            <x-card title="Change password">
                <form method="POST" action="{{ route('user-password.update') }}" novalidate>
                    @csrf
                    @method('PUT')
                    <x-input name="current_password" label="Current password" type="password" autocomplete="current-password" required :error="$errors->updatePassword->first('current_password')" />
                    <x-input name="password" label="New password" type="password" autocomplete="new-password" required help="At least 10 characters." :error="$errors->updatePassword->first('password')" />
                    <x-input name="password_confirmation" label="Confirm new password" type="password" autocomplete="new-password" required />
                    <x-button type="submit">Change password</x-button>
                </form>
            </x-card>

            <x-card title="Notifications" class="mt-4">
                @include('partials.push', ['mode' => 'settings', 'why' => 'Duties, bills to approve, enquiries, GPS and document alerts, even when MOVO is closed.'])
                <form method="POST" action="{{ route('account.notifications') }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="reminder_email" value="0">
                    <x-checkbox name="reminder_email" label="Email me document reminders" switch
                        :checked="(bool) ($user->settings['reminder_email'] ?? true)" :disabled="$user->email === null"
                        :help="$user->email === null ? 'Add an email address to your account to get emails.' : 'Reminders always appear under the bell, whatever you choose here.'" />
                    <x-button type="submit" variant="secondary">Save</x-button>
                </form>
            </x-card>
        </div>

        <div class="col-lg-6">
            <x-card title="Two-factor authentication">
                <x-slot:actions>
                    @if ($user->two_factor_confirmed_at)
                        <x-status tone="success" icon="circle-check">On</x-status>
                    @else
                        <x-status icon="circle-x">Off</x-status>
                    @endif
                </x-slot:actions>

                @if (! $user->two_factor_secret)
                    <p class="text-body-secondary">Ask for a 6-digit code from an authenticator app (Google Authenticator, Microsoft Authenticator) each time you sign in.</p>
                    <form method="POST" action="{{ route('two-factor.enable') }}">
                        @csrf
                        <x-button type="submit" variant="secondary" icon="shield-check">Turn on</x-button>
                    </form>
                @elseif (! $user->two_factor_confirmed_at)
                    <p class="text-body-secondary">Scan this QR code with your authenticator app, then enter the code it shows.</p>
                    <div class="d-inline-block bg-white p-2 rounded mb-2">{!! $user->twoFactorQrCodeSvg() !!}</div>
                    <p class="small text-body-secondary">Cannot scan? Enter this key: <code class="user-select-all">{{ decrypt($user->two_factor_secret) }}</code></p>
                    <form method="POST" action="{{ route('two-factor.confirm') }}" novalidate>
                        @csrf
                        <x-input name="code" label="6-digit code" inputmode="numeric" autocomplete="one-time-code" required :error="$errors->confirmTwoFactorAuthentication->first('code')" />
                        <x-button type="submit">Confirm</x-button>
                    </form>
                @else
                    @if ($showCodes)
                        <div class="alert alert-warning">
                            <p class="fw-semibold mb-2">Save these recovery codes somewhere safe.</p>
                            <p class="small mb-2">Each one signs you in once if you lose your phone.</p>
                            <ul class="list-unstyled font-monospace mb-0 user-select-all">
                                @foreach ($user->recoveryCodes() as $code)<li>{{ $code }}</li>@endforeach
                            </ul>
                        </div>
                    @endif
                    <div class="d-flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('two-factor.regenerate-recovery-codes') }}">
                            @csrf
                            <x-button type="submit" variant="secondary">New recovery codes</x-button>
                        </form>
                        <form method="POST" action="{{ route('two-factor.disable') }}">
                            @csrf
                            @method('DELETE')
                            <x-button type="submit" variant="ghost">Turn off</x-button>
                        </form>
                    </div>
                @endif
            </x-card>
        </div>

        <div class="col-12">
            <x-card title="Sign-in history" flush>
                @if ($loginEvents->isEmpty())
                    <x-empty-state title="No sign-ins recorded yet" icon="clock">Your recent sign-ins will be listed here.</x-empty-state>
                @else
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead><tr><th scope="col">When</th><th scope="col">Event</th><th scope="col">IP address</th><th scope="col">Browser</th></tr></thead>
                            <tbody>
                                @foreach ($loginEvents as $event)
                                    @php [$tone, $label] = $eventTones[$event->event] ?? ['neutral', $event->event]; @endphp
                                    <tr>
                                        <td class="text-nowrap">{{ $event->created_at->timezone($timezone)->format('d M Y, H:i') }}</td>
                                        <td><x-status :tone="$tone">{{ $label }}</x-status></td>
                                        <td class="font-monospace small">{{ $event->ip_address }}</td>
                                        <td class="small text-body-secondary text-truncate" style="max-width: 360px" title="{{ $event->user_agent }}">{{ $event->user_agent }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>
        </div>
    </div>
</x-layouts::app>
