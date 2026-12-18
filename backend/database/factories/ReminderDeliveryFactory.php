<?php

namespace Database\Factories;

use App\Domain\Documents\Models\Document;
use App\Domain\Documents\Models\ReminderDelivery;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ReminderDelivery> */
class ReminderDeliveryFactory extends Factory
{
    protected $model = ReminderDelivery::class;

    public function definition(): array
    {
        return [
            'document_id' => Document::factory(),
            'kind' => 'expiry:30',
            'due_on' => now()->addDays(30)->toDateString(),
            'recipients' => 1,
        ];
    }
}
