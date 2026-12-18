<?php

namespace Database\Factories;

use App\Domain\Tenancy\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * organization_id comes from the current organisation (BelongsToOrganization);
 * wrap calls in CurrentOrganization::runAs() for another organisation.
 *
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    protected $model = Branch::class;

    public function definition(): array
    {
        return [
            'name' => fake()->city().' branch',
            'state_code' => '32',
        ];
    }
}
