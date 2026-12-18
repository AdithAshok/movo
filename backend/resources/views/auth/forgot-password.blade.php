<x-layouts::guest title="Reset password">
    <h1 class="h2 mb-1">Reset your password</h1>
    <p class="text-body-secondary mb-4">Enter your account email and we will send you a reset link. If you only use a mobile number, ask your business owner to reset it.</p>

    <x-session-status />

    <form method="POST" action="{{ route('password.email') }}" novalidate>
        @csrf
        <x-input name="email" label="Email" type="email" autocomplete="email" required autofocus />
        <x-button type="submit" class="w-100">Send reset link</x-button>
    </form>

    <p class="text-center small mt-4 mb-0"><a href="{{ route('login') }}">Back to sign in</a></p>
</x-layouts::guest>
