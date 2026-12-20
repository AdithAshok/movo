@php $user = auth()->user(); @endphp
<div class="dropdown">
    <button type="button" class="btn btn-ghost d-flex align-items-center gap-2" data-bs-toggle="dropdown" aria-expanded="false">
        <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-primary-subtle text-primary-emphasis fw-semibold small" style="width: 28px; height: 28px" aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
        <span class="d-none d-md-inline">{{ $user->name }}</span>
        <span class="visually-hidden d-md-none">{{ $user->name }}, account menu</span>
    </button>
    <ul class="dropdown-menu dropdown-menu-end">
        <li class="px-3 py-2 small text-body-secondary">{{ $user->email ?? $user->phone }}</li>
        <li><hr class="dropdown-divider"></li>
        <li><a class="dropdown-item d-flex align-items-center gap-2" href="{{ route('account.security') }}"><x-icon name="shield-check" /> Account & security</a></li>
        {{-- Phones have no theme button in the top bar. --}}
        <li class="d-lg-none"><hr class="dropdown-divider"></li>
        @foreach (['light' => ['Light', 'sun'], 'dark' => ['Dark', 'moon'], 'system' => ['Same as phone', 'monitor']] as $choice => [$label, $icon])
            <li class="d-lg-none"><button type="button" class="dropdown-item d-flex align-items-center gap-2" role="menuitemradio" aria-checked="false" data-theme-choice="{{ $choice }}"><x-icon :name="$icon" /> {{ $label }}</button></li>
        @endforeach
        <li class="d-lg-none"><hr class="dropdown-divider"></li>
        <li>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="dropdown-item d-flex align-items-center gap-2"><x-icon name="log-out" /> Sign out</button>
            </form>
        </li>
    </ul>
</div>
