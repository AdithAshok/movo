<?php

namespace Database\Factories;

use App\Domain\Parties\Models\Party;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Party> */
class PartyFactory extends Factory
{
    protected $model = Party::class;

    public function definition(): array
    {
        return [
            'kind' => 'individual',
            'name' => fake()->firstName().' '.fake()->lastName(),
            'phone' => '+919'.fake()->unique()->numerify('#########'),
            'state_code' => '32',
            'is_customer' => true,
        ];
    }
}
