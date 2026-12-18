<x-layouts::guest title="Sign in">
    <h1 class="h2 mb-1">Sign in</h1>
    <p class="text-body-secondary mb-4">Use your email address or mobile number.</p>

    <x-session-status />

    <form method="POST" action="{{ route('login') }}" novalidate>
        @csrf
        <x-input name="login" label="Email or mobile number" autocomplete="username" required autofocus />
        <x-input name="password" label="Password" type="password" autocomplete="current-password" required />
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="remember" id="remember" value="1">
                <label class="form-check-label" for="remember">Keep me signed in</label>
            </div>
            <a href="{{ route('password.request') }}" class="small">Forgot password?</a>
        </div>
        <x-button type="submit" class="w-100">Sign in</x-button>
    </form>

    @if (Route::has('register'))
        <p class="text-center text-body-secondary small mt-4 mb-0">New to MOVO? <a href="{{ route('register') }}">Create an account</a></p>
    @endif
</x-layouts::guest>
