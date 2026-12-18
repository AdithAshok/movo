<?php

namespace Database\Factories;

use App\Domain\Audit\AuditLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AuditLog> */
class AuditLogFactory extends Factory
{
    protected $model = AuditLog::class;

    public function definition(): array
    {
        return [
            'subject_type' => 'branch',
            'subject_id' => 1,
            'event' => 'updated',
            'changes' => ['name' => ['Old', 'New']],
        ];
    }
}
