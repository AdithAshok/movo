<x-layouts::guest title="Invitation not valid">
    <h1 class="h2 mb-1">This link no longer works</h1>
    <p class="text-body-secondary mb-4">The invitation was already used, cancelled or has expired. Ask the person who invited you for a new link.</p>
    <x-button :href="route('login')" variant="secondary" class="w-100">Go to sign in</x-button>
</x-layouts::guest>
