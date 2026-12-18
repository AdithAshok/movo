<?php

/*
| Default service schedule offered for each vehicle (editable per vehicle afterwards).
| [label, every km (or null), every months (or null)]: due at whichever comes first.
*/
return [
    'defaults' => [
        ['Service', 15000, 12],
        ['Tyres', 40000, 36],
        ['Battery', null, 36],
        ['AC service', null, 12],
    ],

    // "Due soon" starts this far ahead of the due km or date.
    'due_soon_km' => 1000,
    'due_soon_days' => 30,
];
