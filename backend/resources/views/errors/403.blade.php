<x-layouts::guest title="No access">
    <h1 class="h2 mb-1">You do not have access</h1>
    <p class="text-body-secondary mb-4">{{ $exception->getMessage() ?: 'Your role does not allow this. Ask the business owner if you need it.' }}</p>
    @auth
        <x-button :href="url('/')" variant="secondary" class="w-100 mb-2">Go to home</x-button>
        <form method="POST" action="{{ route('logout') }}">@csrf<x-button type="submit" variant="ghost" class="w-100">Sign out</x-button></form>
    @else
        <x-button :href="route('login')" class="w-100">Sign in</x-button>
    @endauth
</x-layouts::guest>
