<?php

namespace Database\Factories;

use App\Domain\Billing\Models\Receipt;
use App\Domain\Ledger\Models\Account;
use App\Domain\Parties\Models\Party;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Receipt> */
class ReceiptFactory extends Factory
{
    protected $model = Receipt::class;

    public function definition(): array
    {
        return [
            'number' => 'RC/TEST/'.fake()->unique()->numerify('#####'),
            'party_id' => Party::factory(),
            'received_on' => now('Asia/Kolkata')->toDateString(),
            'amount_minor' => 300000,
            'method' => 'upi',
            'account_id' => Account::factory(),
        ];
    }
}
