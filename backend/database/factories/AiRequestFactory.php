<?php

namespace Database\Factories;

use App\Domain\Ai\Models\AiRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AiRequest> */
class AiRequestFactory extends Factory
{
    protected $model = AiRequest::class;

    public function definition(): array
    {
        return [
            'question' => 'What was the profit last month?',
            'answer' => 'Profit was ₹4,800.',
            'status' => 'answered',
            'tool_calls' => [],
            'unverified' => [],
            'model' => 'claude-opus-5-5',
            'input_tokens' => 1200,
            'output_tokens' => 80,
        ];
    }
}
