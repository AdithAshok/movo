<?php

namespace Database\Factories;

use App\Domain\Documents\Models\Document;
use App\Domain\Fleet\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An optional vehicle document (required ones are created automatically with the vehicle).
 *
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
{
    protected $model = Document::class;

    public function definition(): array
    {
        return [
            'documentable_type' => 'vehicle',
            'documentable_id' => fn () => Vehicle::factory()->create()->id,
            'type' => 'permit_state',
            'number' => fake()->bothify('KL/SP/####/##'),
            'expires_on' => now()->addYear()->toDateString(),
        ];
    }
}
