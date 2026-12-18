<x-layouts::guest title="Confirm password">
    <h1 class="h2 mb-1">Confirm your password</h1>
    <p class="text-body-secondary mb-4">This is a security setting. Enter your password to continue.</p>

    <form method="POST" action="{{ route('password.confirm.store') }}" novalidate>
        @csrf
        <x-input name="password" label="Password" type="password" autocomplete="current-password" required autofocus />
        <x-button type="submit" class="w-100">Continue</x-button>
    </form>
</x-layouts::guest>
