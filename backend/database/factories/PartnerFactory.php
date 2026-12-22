<?php

namespace Database\Factories;

use App\Domain\Parties\Models\Partner;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Partner> */
class PartnerFactory extends Factory
{
    protected $model = Partner::class;

    public function definition(): array
    {
        return ['type' => 'hotel', 'name' => fake()->company().' Resort', 'place' => 'Munnar', 'phone' => '+919847033333', 'has_tie_up' => false];
    }
}
