<?php

namespace Database\Factories;

use App\Domain\Documents\Models\Document;
use App\Domain\Documents\Models\DocumentVersion;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<DocumentVersion> */
class DocumentVersionFactory extends Factory
{
    protected $model = DocumentVersion::class;

    public function definition(): array
    {
        return [
            'document_id' => Document::factory(),
            'path' => 'test/'.Str::uuid().'.pdf',
            'original_name' => 'permit.pdf',
            'mime' => 'application/pdf',
            'size' => 2048,
            'sha256' => hash('sha256', Str::random()),
        ];
    }
}
