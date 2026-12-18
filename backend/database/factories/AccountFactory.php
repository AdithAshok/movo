<?php

namespace Database\Factories;

use App\Domain\Ledger\Models\Account;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Account> */
class AccountFactory extends Factory
{
    protected $model = Account::class;

    public function definition(): array
    {
        return [
            'code' => (string) fake()->unique()->numberBetween(1000, 1099),
            'name' => fake()->unique()->randomElement(['Cash in hand', 'SBI current', 'FASTag', 'HDFC savings', 'Petty cash']).' '.fake()->unique()->numberBetween(1, 9999),
            'type' => 'asset',
            'money_kind' => 'bank',
        ];
    }
}
