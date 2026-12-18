<x-layouts::guest title="Choose a new password">
    <h1 class="h2 mb-4">Choose a new password</h1>

    <form method="POST" action="{{ route('password.update') }}" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">
        <x-input name="email" label="Email" type="email" autocomplete="email" :value="$request->email" required />
        <x-input name="password" label="New password" type="password" autocomplete="new-password" required autofocus help="At least 10 characters." />
        <x-input name="password_confirmation" label="Confirm new password" type="password" autocomplete="new-password" required />
        <x-button type="submit" class="w-100">Save password</x-button>
    </form>
</x-layouts::guest>
