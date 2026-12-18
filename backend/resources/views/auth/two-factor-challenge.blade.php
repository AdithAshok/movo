<x-layouts::guest title="Two-factor authentication">
    <h1 class="h2 mb-1">Enter your code</h1>
    <p class="text-body-secondary mb-4">Open your authenticator app and enter the 6-digit code for MOVO.</p>

    <form method="POST" action="{{ route('two-factor.login.store') }}" novalidate>
        @csrf
        <x-input name="code" label="6-digit code" inputmode="numeric" autocomplete="one-time-code" autofocus />
        <details class="mb-3" @if ($errors->has('recovery_code')) open @endif>
            <summary class="small mb-2">Lost your phone? Use a recovery code</summary>
            <x-input name="recovery_code" label="Recovery code" autocomplete="off" />
        </details>
        <x-button type="submit" class="w-100">Verify</x-button>
    </form>
</x-layouts::guest>
