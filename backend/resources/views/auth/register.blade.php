<x-layouts::guest title="Create account">
    <h1 class="h2 mb-1">Create your account</h1>
    <p class="text-body-secondary mb-4">You will be the owner of your business on MOVO.</p>

    <form method="POST" action="{{ route('register') }}" novalidate>
        @csrf
        <x-input name="name" label="Your name" autocomplete="name" required autofocus />
        <x-input name="email" label="Email" type="email" autocomplete="email" required help="We send a link to confirm it." />
        <x-input name="phone" label="Mobile number" type="tel" autocomplete="tel" inputmode="tel" help="Optional. Lets you sign in with your mobile number." />
        <x-input name="organization_name" label="Business name" autocomplete="organization" required />
        <x-input name="state_code" label="State" type="select" required help="Where your business is registered for GST.">
            <option value="">Choose…</option>
            @foreach (config('india.states') as $code => $state)
                <option value="{{ $code }}" @selected(old('state_code') === (string) $code)>{{ $state }}</option>
            @endforeach
        </x-input>
        <x-input name="password" label="Password" type="password" autocomplete="new-password" required help="At least 10 characters." />
        <x-input name="password_confirmation" label="Confirm password" type="password" autocomplete="new-password" required />
        <x-button type="submit" class="w-100 mt-2">Create account</x-button>
    </form>

    <p class="text-center text-body-secondary small mt-4 mb-0">Already have an account? <a href="{{ route('login') }}">Sign in</a></p>
</x-layouts::guest>
