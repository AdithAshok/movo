<?php

namespace Database\Factories;

use App\Domain\Ledger\Models\JournalEntry;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<JournalEntry> */
class JournalEntryFactory extends Factory
{
    protected $model = JournalEntry::class;

    public function definition(): array
    {
        return [
            'number' => 'JV/TEST/'.fake()->unique()->numerify('#####'),
            'entry_date' => now('Asia/Kolkata')->toDateString(),
            'narration' => 'Test entry',
            'idempotency_key' => 'test:'.Str::uuid(),
        ];
    }
}
