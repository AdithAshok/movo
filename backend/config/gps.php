<?php

use App\Domain\Telemetry\Providers\Navilap;

/*
| GPS vendors MOVO can read. Each organisation picks one per vehicle on Settings → GPS tracking.
| A new vendor is a class implementing App\Domain\Telemetry\Providers\Provider plus an entry here.
*/
return [
    'providers' => [
        'navilap' => [
            'label' => 'Navilap',
            'class' => Navilap::class,
            'url' => env('NAVILAP_URL', 'https://navilap.com/gps/public/api/v1/vehicles/location/data'),
            'login_label' => 'Username',
            'login_help' => 'The username Navilap gave for this vehicle, often its registration number.',
        ],
    ],

    'poll_seconds' => 60,          // ask the vendor at most this often per organisation
    'moving_kmh' => 5,             // at or above: Moving
    'stale_minutes' => 15,         // no fix for longer: Parked (ignition off) or Not reporting
    'alert_kmh' => 10,             // moving this fast with no duty running sends an alert
    'alert_quiet_minutes' => 60,   // then no repeat for this long
    'idle_alert_minutes' => 20,    // engine on while standing this long sends an alert (once per stop)
    'km_mismatch_percent' => 10,   // GPS km vs odometer km on a duty
    'speed_limit_kmh' => 80,       // over-speed above this, unless the organisation sets its own on Settings → GPS tracking
    'stop_minutes' => 5,           // standing at least this long ends a trip; shorter is traffic
    'idle_litres_per_hour' => 0.8,  // estimate of diesel burnt with the engine on, standing (analytics idling cost)
    'insights' => [                // rule thresholds on /insights
        'no_duty_km' => 5,         // km a week driven with no duty
        'idle_minutes' => 60,      // engine on, standing, a week
        'night_percent' => 15,     // share of duty driving at night
    ],
    'plan' => [                    // trip planner (Google routes)
        'drive_hours_a_day' => 10, // past this, plan a night's halt
        'halt_hours' => 9,
        'default_kmpl' => 10,      // until the vehicle has two full-tank fills
    ],
    'retention_days' => 365,       // positions older than this are deleted after their day totals are saved
];
