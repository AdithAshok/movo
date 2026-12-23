<?php

namespace Database\Factories;

use App\Domain\Parties\Models\PartnerCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<PartnerCategory> */
class PartnerCategoryFactory extends Factory
{
    protected $model = PartnerCategory::class;

    public function definition(): array
    {
        $name = 'Glamping '.fake()->unique()->numberBetween(1, 99999);

        return ['key' => Str::slug($name), 'name' => $name, 'group' => 'stay'];
    }
}
