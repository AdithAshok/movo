<?php

namespace Database\Factories;

use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\Income;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Income> */
class IncomeFactory extends Factory
{
    protected $model = Income::class;

    public function definition(): array
    {
        return ['category' => 'commission', 'amount_minor' => 150000, 'received_on' => now()->toDateString(), 'account_id' => Account::factory()];
    }
}
