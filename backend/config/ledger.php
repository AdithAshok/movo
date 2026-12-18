<?php

/*
| Accounts MOVO posts to by itself, keyed by system_key. They are created in an organisation the
| first time they are needed, so existing organisations need no setup step. Money accounts
| (cash, banks, FASTag) are added by the business on the Money accounts page (codes 1000-1099).
|
| shortcut: a flat chart; statements group accounts by type only. Add sub-groups (fixed assets, duties and taxes...) when the CA asks.
*/
return [
    'system' => [
        'receivables' => ['1200', 'Customers (receivable)', 'asset'],      // advances leave a customer in credit (negative)
        'vehicles' => ['1600', 'Vehicles (book value)', 'asset'],          // cost less depreciation, per vehicle
        'drivers' => ['1300', 'Drivers (advances and dues)', 'asset'],   // positive: driver owes us; negative: we owe the driver
        'vehicle_loans' => ['2100', 'Vehicle loans', 'liability'],         // per vehicle
        'capital' => ['3000', "Owner's capital", 'equity'],              // money the owner put in
        'drawings' => ['3100', "Owner's drawings", 'equity'],            // money the owner took out (debit balance)
        'opening_balance' => ['3900', 'Opening balances', 'equity'],
        'trip_income' => ['4000', 'Trip income', 'income'],
        'charges_recovered' => ['4100', 'Toll, parking and permits recovered', 'income'],
        'fuel' => ['5000', 'Fuel', 'expense'],
        'tolls_parking' => ['5100', 'Toll and parking', 'expense'],
        'permits' => ['5110', 'Permits and border tax', 'expense'],
        'repairs' => ['5200', 'Repairs and service', 'expense'],
        'driver_pay' => ['5300', 'Driver pay', 'expense'],
        'food_stay' => ['5400', 'Food and stay', 'expense'],
        'cleaning' => ['5500', 'Cleaning', 'expense'],
        'insurance' => ['5600', 'Vehicle insurance', 'expense'],
        'vehicle_tax' => ['5610', 'Road tax, fitness and pollution', 'expense'],
        'loan_interest' => ['5700', 'Loan interest', 'expense'],
        'depreciation' => ['5800', 'Depreciation', 'expense'],
        'other_expenses' => ['5900', 'Other expenses', 'expense'],
    ],

    // Expense category => system account it is booked to.
    'expense_accounts' => [
        'fuel' => 'fuel', 'toll' => 'tolls_parking', 'parking' => 'tolls_parking',
        'permit' => 'permits', 'border_tax' => 'permits', 'food' => 'food_stay',
        'repair' => 'repairs', 'cleaning' => 'cleaning', 'insurance' => 'insurance', 'vehicle_tax' => 'vehicle_tax', 'other' => 'other_expenses',
    ],

    // Accounts the business adds itself (journal page), by type: the next free code in its range.
    'custom_codes' => ['asset' => [1700, 1999], 'liability' => [2200, 2999], 'equity' => [3200, 3899], 'income' => [4500, 4999], 'expense' => [6000, 6999]],
];
