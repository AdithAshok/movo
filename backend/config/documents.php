<?php

/*
| Document types per record type (morph alias). One document per type per record.
| expires: the document has an expiry date that drives Expiring / Expired status and reminders.
| required: created as a "Missing" placeholder when the record is added, so gaps show on Compliance.
| amount: ask for the amount paid (premium, tax).
| from_driver: number and expiry are edited on the driver profile and copied here.
*/
return [
    'vehicle' => [
        'rc' => ['label' => 'Registration certificate (RC)', 'expires' => false, 'required' => true],
        'insurance' => ['label' => 'Insurance', 'expires' => true, 'required' => true, 'amount' => true],
        'fitness' => ['label' => 'Fitness certificate', 'expires' => true, 'required' => true],
        'puc' => ['label' => 'Pollution certificate (PUC)', 'expires' => true, 'required' => true],
        'tax' => ['label' => 'Road tax', 'expires' => true, 'required' => true, 'amount' => true],
        'permit_state' => ['label' => 'State permit', 'expires' => true, 'required' => false, 'amount' => true],
        'permit_national' => ['label' => 'National / All India Tourist Permit', 'expires' => true, 'required' => false, 'amount' => true],
    ],
    'driver' => [
        'licence' => ['label' => 'Driving licence', 'expires' => true, 'required' => true, 'from_driver' => true],
        'badge' => ['label' => 'PSV badge', 'expires' => true, 'required' => false],
        'id_proof' => ['label' => 'ID proof', 'expires' => false, 'required' => false,
            'hint' => 'If you upload an Aadhaar card, mask the first 8 digits first. MOVO does not need the full number.'],
    ],
];
