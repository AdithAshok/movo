<x-layouts::guest title="Invitation">
    <h1 class="h2 mb-1">Join {{ $organization->name }}</h1>
    <p class="text-body-secondary mb-4">{{ $invitation->name }}, you are invited as <strong>{{ $invitation->role->label() }}</strong>.</p>

    @if ($existing)
        @auth
            @if (auth()->user()->is($existing))
                <form method="POST" action="{{ route('invitations.accept', $token) }}">
                    @csrf
                    <x-button type="submit" class="w-100">Join {{ $organization->name }}</x-button>
                </form>
            @else
                <p>You are signed in as {{ auth()->user()->name }}. Sign out, then open this link again to accept as {{ $invitation->name }}.</p>
                <form method="POST" action="{{ route('logout') }}">@csrf<x-button type="submit" variant="secondary" class="w-100">Sign out</x-button></form>
            @endif
        @else
            <p>You already have a MOVO account. Sign in to accept.</p>
            <x-button :href="route('login')" class="w-100">Sign in</x-button>
        @endauth
    @else
        @auth
            <p>You are signed in as {{ auth()->user()->name }}. Sign out first: this invitation creates a new account for {{ $invitation->email ?? $invitation->phone }}.</p>
            <form method="POST" action="{{ route('logout') }}">@csrf<x-button type="submit" variant="secondary" class="w-100">Sign out</x-button></form>
        @else
            <form method="POST" action="{{ route('invitations.accept', $token) }}" novalidate>
                @csrf
                <p class="small text-body-secondary">You will sign in with <strong>{{ $invitation->email ?? $invitation->phone }}</strong>.</p>
                <x-input name="password" label="Choose a password" type="password" autocomplete="new-password" required autofocus help="At least 10 characters." />
                <x-input name="password_confirmation" label="Confirm password" type="password" autocomplete="new-password" required />
                <x-button type="submit" class="w-100">Join {{ $organization->name }}</x-button>
            </form>
        @endauth
    @endif
</x-layouts::guest>
