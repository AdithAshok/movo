<?php

// Icons render through the svg() helper in resources/views/components/icon.blade.php.
// Skipping blade-icons' own components avoids registering ~2,400 Blade components at boot
// and the clash between its <x-icon> and ours.
return [
    'components' => [
        'disabled' => true,
        'default' => null,
    ],
];
