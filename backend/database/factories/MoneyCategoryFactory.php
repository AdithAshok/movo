<?php

namespace Database\Factories;

use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\MoneyCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<MoneyCategory> */
class MoneyCategoryFactory extends Factory
{
    protected $model = MoneyCategory::class;

    public function definition(): array
    {
        $name = 'AdBlue '.fake()->unique()->numberBetween(1, 99999);

        return ['type' => 'expense', 'key' => Str::slug($name), 'name' => $name, 'account_id' => Account::factory()->state(['type' => 'expense', 'money_kind' => null, 'code' => (string) fake()->unique()->numberBetween(6000, 6999)])];
    }
}
