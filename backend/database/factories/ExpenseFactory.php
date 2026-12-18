<?php

namespace Database\Factories;

use App\Domain\Expenses\Models\Expense;
use App\Domain\Fleet\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Expense> */
class ExpenseFactory extends Factory
{
    protected $model = Expense::class;

    public function definition(): array
    {
        return [
            'spent_on' => now('Asia/Kolkata')->toDateString(),
            'category' => 'toll',
            'amount_minor' => 18000,
            'paid_by' => 'driver',
            'billable' => true,
            'vehicle_id' => Vehicle::factory(),
        ];
    }
}
