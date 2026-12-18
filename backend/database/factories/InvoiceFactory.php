<?php

namespace Database\Factories;

use App\Domain\Billing\Models\Invoice;
use App\Domain\Parties\Models\Party;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Invoice> */
class InvoiceFactory extends Factory
{
    protected $model = Invoice::class;

    public function definition(): array
    {
        return [
            'number' => 'INV/TEST/'.fake()->unique()->numerify('#####'),
            'party_id' => Party::factory(),
            'invoice_date' => now('Asia/Kolkata')->toDateString(),
            'total_minor' => 980000,
        ];
    }
}
