<div class="dropdown">
    <button type="button" class="btn btn-ghost btn-icon" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Colour theme" title="Colour theme">
        <x-icon name="sun" size="20" class="theme-icon-light" />
        <x-icon name="moon" size="20" class="theme-icon-dark" />
    </button>
    <ul class="dropdown-menu dropdown-menu-end" role="menu">
        @foreach (['light' => ['Light', 'sun'], 'dark' => ['Dark', 'moon'], 'system' => ['System', 'monitor']] as $choice => [$label, $icon])
            <li role="none">
                <button type="button" class="dropdown-item d-flex align-items-center gap-2" role="menuitemradio" aria-checked="false" data-theme-choice="{{ $choice }}">
                    <x-icon :name="$icon" /> {{ $label }}
                </button>
            </li>
        @endforeach
    </ul>
</div>
