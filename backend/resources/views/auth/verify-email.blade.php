<x-layouts::guest title="Confirm your email">
    <h1 class="h2 mb-1">Confirm your email</h1>
    <p class="text-body-secondary mb-4">We sent a link to <strong>{{ auth()->user()->email }}</strong>. Open it to start using MOVO.</p>

    <x-session-status />

    <form method="POST" action="{{ route('verification.send') }}" class="mb-2">
        @csrf
        <x-button type="submit" variant="secondary" class="w-100">Send the link again</x-button>
    </form>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <x-button type="submit" variant="ghost" class="w-100">Sign out</x-button>
    </form>
</x-layouts::guest>
