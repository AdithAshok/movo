<?php

namespace App\Domain\Documents;

use App\Domain\Documents\Models\Document;
use App\Domain\Documents\Models\DocumentVersion;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\People\Models\Driver;
use App\Support\Images;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Document catalogue (config/documents.php), placeholders, status queries and uploads. */
final class Documents
{
    /** @return array<string, array{label: string, expires: bool, required: bool, amount?: bool, from_driver?: bool, hint?: string}> */
    public static function typesFor(string $owner): array
    {
        return config("documents.{$owner}", []);
    }

    /** @return array{label: string, expires: bool, required: bool, amount?: bool, from_driver?: bool, hint?: string} */
    public static function definition(string $owner, string $type): array
    {
        return self::typesFor($owner)[$type] ?? throw new InvalidArgumentException("Unknown document type {$owner}.{$type}");
    }

    /** @return list<string> type keys that have an expiry date, across all record types */
    public static function expiringTypes(): array
    {
        $types = [];
        foreach (config('documents') as $definitions) {
            foreach ($definitions as $type => $definition) {
                if ($definition['expires']) {
                    $types[] = $type;
                }
            }
        }

        return $types;
    }

    /**
     * Documents of vehicles and drivers that are not archived: what Compliance, reminders and the dashboard count.
     *
     * @return Builder<Document>
     */
    public static function ofActiveRecords(): Builder
    {
        return Document::query()
            ->whereHasMorph('documentable', [Vehicle::class, Driver::class], fn (Builder $q) => $q->whereNull('archived_at'));
    }

    /** Create "Missing" rows for the record's required document types, so gaps are visible. */
    public static function ensureRequired(Model $owner): void
    {
        foreach (self::typesFor($owner->getMorphClass()) as $type => $definition) {
            if ($definition['required']) {
                Document::firstOrCreate(['documentable_type' => $owner->getMorphClass(), 'documentable_id' => $owner->getKey(), 'type' => $type]);
            }
        }
    }

    /** The driver profile is the only place the licence number and expiry are edited. */
    public static function syncDriverLicence(Driver $driver): void
    {
        $document = Document::firstOrNew(['documentable_type' => 'driver', 'documentable_id' => $driver->id, 'type' => 'licence']);
        $document->fill(['number' => $driver->licence_no, 'expires_on' => $driver->licence_expiry?->toDateString()]);
        if (! $document->exists || $document->isDirty()) {
            $document->save();
        }
    }

    /**
     * Limit a document query to one status. Must match Document::status().
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query  a Document query
     */
    public static function whereStatus(Builder $query, ExpiryStatus $status, CarbonInterface $today): void
    {
        $expiring = self::expiringTypes();
        $from = $today->toDateString();
        $warn = $today->copy()->addDays(ExpiryStatus::WARN_DAYS)->toDateString();
        $datedValid = fn (Builder $q) => $q->whereNotIn('type', $expiring)->orWhere('expires_on', '>', $warn);

        match ($status) {
            ExpiryStatus::Expired => $query->whereIn('type', $expiring)->where('expires_on', '<', $from),
            ExpiryStatus::Expiring => $query->whereIn('type', $expiring)->whereBetween('expires_on', [$from, $warn]),
            ExpiryStatus::Missing => $query->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q->whereIn('type', $expiring)->whereNull('expires_on'))
                ->orWhere(fn (Builder $q) => $q->whereNull('current_version_id')->where($datedValid))),
            ExpiryStatus::Valid => $query->whereNotNull('current_version_id')->where($datedValid),
        };
    }

    /**
     * Store a new copy and make it current. The document's details are updated to what this
     * copy says, and verification is cleared because nobody has checked the new file yet.
     *
     * @param  array{number?: ?string, issued_on?: ?string, expires_on?: ?string, amount_minor?: ?int}  $details
     */
    public static function addVersion(Document $document, UploadedFile $file, array $details, User $uploader): DocumentVersion
    {
        $directory = "orgs/{$document->organization_id}/documents/{$document->id}";

        if ($file->getMimeType() === 'application/pdf') {
            $path = $file->storeAs($directory, Str::uuid().'.pdf', 'local');
            [$mime, $size] = ['application/pdf', (int) $file->getSize()];
        } else {
            // Scans stay sharp enough to read (2400 px) and lose their photo metadata.
            [$path, $size] = Images::storeJpeg($file, $directory, 2400);
            $mime = 'image/jpeg';
        }

        return DB::transaction(function () use ($document, $file, $details, $uploader, $path, $mime, $size) {
            $document->fill($details);
            $version = $document->versions()->create([
                'path' => $path,
                'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
                'mime' => $mime,
                'size' => $size,
                'sha256' => hash('sha256', (string) Storage::disk('local')->get((string) $path)),
                'number' => $document->number,
                'issued_on' => $document->issued_on?->toDateString(),
                'expires_on' => $document->expires_on?->toDateString(),
                'uploaded_by' => $uploader->id,
            ]);
            $document->forceFill(['current_version_id' => $version->id, 'verified_at' => null, 'verified_by' => null])->save();

            return $version;
        });
    }
}
