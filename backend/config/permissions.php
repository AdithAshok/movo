<?php

/*
| MOVO permission catalogue and role templates.
|
| Permissions are defined here in code. Every organisation gets its own copy of the template
| roles at sign-up and may edit them (except Owner). When a module adds a permission, run
| `php artisan movo:sync-permissions` on deploy: it creates the permission and grants it to
| each organisation's role that still has a template name listing it.
*/
return [

    'groups' => [
        'General' => [
            'dashboard.view' => 'See the dashboard',
            'activity.view' => 'See the change history of records',
            'data.export' => 'Export lists to CSV',
        ],
        'Team' => [
            'users.view' => 'See team members',
            'users.manage' => 'Invite, change and deactivate team members',
            'roles.manage' => 'Create and edit roles',
        ],
        'Fleet' => [
            'vehicles.view' => 'See vehicles',
            'vehicles.manage' => 'Add, edit and archive vehicles',
            'drivers.view' => 'See drivers',
            'drivers.manage' => 'Add, edit and archive drivers',
        ],
        'Bookings' => [
            'bookings.view' => 'See bookings and quotes',
            'bookings.manage' => 'Create bookings, send quotes, confirm, cancel, change dates and follow up',
            'bookings.review' => 'Approve or reject enquiries sent by the team (anyone signed in can send one)',
        ],
        'Duties' => [
            'duties.view' => 'See duties, duty slips and the calendar',
            'duties.manage' => 'Assign vehicles and drivers, record odometer readings, correct a trip\'s start and end',
            'duties.delete' => 'Delete a trip entered by mistake (its driver pay is reversed)',
        ],
        'Expenses' => [
            'expenses.view' => 'See expenses and receipts',
            'expenses.manage' => 'Record expenses',
            'expenses.approve' => 'Approve or reject expenses',
        ],
        'Invoices and payments' => [
            'billing.view' => 'See invoices, payments received and customer balances',
            'billing.manage' => 'Issue and cancel invoices, record and cancel payments',
        ],
        'Money' => [
            'money.view' => 'See money accounts, balances, statements and the trial balance',
            'money.manage' => 'Add money accounts, opening balances and transfers',
        ],
        'Settings' => [
            'settings.manage' => 'Change the business profile and rate cards',
        ],
        'Customers and suppliers' => [
            'parties.view' => 'See customers and suppliers',
            'parties.manage' => 'Add, edit and archive customers and suppliers',
        ],
        'Maintenance' => [
            'maintenance.view' => 'See service schedules and garage visits',
            'maintenance.manage' => 'Record services and edit service schedules',
            'maintenance.reminders' => 'Receive service due reminders',
        ],
        'GPS tracking' => [
            'gps.view' => 'See where vehicles are on the live map',
            'gps.alerts' => 'Receive GPS alerts: moving with no duty, arriving at or leaving a place, engine running while parked, tracker not reporting',
            'gps.share' => 'Send passengers a live location link for a trip',
        ],
        'MOVO AI' => [
            'ai.use' => 'Ask MOVO AI questions about the business (it reads only what you can see)',
        ],
        'Documents' => [
            'documents.view' => 'See and download documents',
            'documents.manage' => 'Upload, replace and verify documents',
            'documents.reminders' => 'Receive document expiry reminders',
        ],
    ],

    // Owner is not listed: it is locked and passes every check (Gate::before in AppServiceProvider); it is shown as
    // "Super admin". The everyday set is Super admin, Admin, Office Staff and Driver; the others are specialist roles.
    'templates' => [
        'Admin' => ['*'],
        'Office Staff' => [
            'dashboard.view', 'vehicles.view', 'drivers.view', 'documents.view', 'maintenance.view',
            'parties.view', 'parties.manage', 'bookings.view', 'bookings.manage', 'bookings.review', 'duties.view', 'duties.manage',
            'expenses.view', 'expenses.manage', 'gps.view', 'gps.share',
        ],
        'Fleet Manager' => [
            'dashboard.view', 'activity.view', 'data.export', 'users.view', 'parties.view', 'bookings.view',
            'duties.view', 'duties.manage', 'expenses.view', 'expenses.manage',
            'vehicles.view', 'vehicles.manage', 'drivers.view', 'drivers.manage',
            'documents.view', 'documents.manage', 'documents.reminders', 'maintenance.view', 'maintenance.manage', 'maintenance.reminders',
            'gps.view', 'gps.alerts', 'gps.share',
        ],
        'Accountant' => [
            'dashboard.view', 'data.export', 'vehicles.view', 'drivers.view', 'documents.view',
            'parties.view', 'parties.manage', 'bookings.view', 'duties.view', 'maintenance.view',
            'expenses.view', 'expenses.manage', 'expenses.approve', 'money.view', 'money.manage', 'billing.view', 'billing.manage',
        ],
        'Booking Manager' => [
            'dashboard.view', 'vehicles.view', 'drivers.view', 'documents.view',
            'parties.view', 'parties.manage', 'bookings.view', 'bookings.manage', 'bookings.review', 'duties.view', 'duties.manage',
            'expenses.view', 'billing.view', 'billing.manage', 'gps.view', 'gps.share',
        ],
        'Mechanic' => ['vehicles.view', 'documents.view', 'maintenance.view', 'maintenance.manage', 'maintenance.reminders'],
        'Driver' => [],
    ],

    'owner_role' => 'Owner',
];
