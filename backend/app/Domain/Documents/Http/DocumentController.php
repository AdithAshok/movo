<?php

namespace App\Domain\Documents\Http;

use App\Domain\Documents\Documents;
use App\Domain\Documents\Models\Document;
use App\Domain\Documents\Models\DocumentVersion;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\People\Models\Driver;
use App\Support\Images;
use App\Support\Money;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController
{
    /** Record types that can hold documents, by morph alias. Lookups go through the tenant-scoped models. */
    private const OWNERS = ['vehicle' => Vehicle::class, 'driver' => Driver::class];

    public function index(): View
    {
        return view('documents.index');
    }

    public function show(Document $document): View
    {
        return view('documents.show', [
            'document' => $document->load(['documentable', 'versions.uploader', 'verifier']),
        ]);
    }

    /** Start an optional document (required ones exist from the moment the record is added). */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'documentable_type' => ['required', Rule::in(array_keys(self::OWNERS))],
            'documentable_id' => ['required', 'integer'],
            'type' => ['required', 'string'],
        ]);
        $owner = self::OWNERS[$data['documentable_type']]::findOrFail($data['documentable_id']);
        $request->validate(['type' => [Rule::in(array_keys(Documents::typesFor($data['documentable_type'])))]]);

        $document = Document::firstOrCreate(['documentable_type' => $owner->getMorphClass(), 'documentable_id' => $owner->getKey(), 'type' => $data['type']]);

        return to_route('documents.show', $document);
    }

    public function update(Request $request, Document $document): RedirectResponse
    {
        $document->update($this->details($request, $document));

        return to_route('documents.show', $document)->with('status', 'Details saved.');
    }

    public function upload(Request $request, Document $document): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240', function (string $attribute, mixed $file, Closure $fail) {
                if ($file instanceof UploadedFile && $file->getMimeType() !== 'application/pdf' && Images::tooLarge($file)) {
                    $fail('This image is too large. Scan or photograph it at a normal resolution.');
                }
            }],
        ], [
            'file.mimes' => 'Upload a PDF or a photo (JPG, PNG or WebP).',
            'file.max' => 'The file must be under 10 MB.',
        ]);

        Documents::addVersion($document, $request->file('file'), $this->details($request, $document), $request->user());

        return to_route('documents.show', $document)->with('status', 'New copy uploaded. It needs to be verified.');
    }

    public function file(Document $document, DocumentVersion $version): StreamedResponse
    {
        $name = str($document->label())->slug().'-'.$version->created_at->format('Y-m-d').($version->mime === 'application/pdf' ? '.pdf' : '.jpg');

        return Storage::disk('local')->response($version->path, $name, [
            'Content-Type' => $version->mime,
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function verify(Request $request, Document $document): RedirectResponse
    {
        abort_unless($document->hasCopy(), 422, 'Upload a copy before verifying.');
        $document->forceFill(['verified_at' => now(), 'verified_by' => $request->user()->id])->save();

        return to_route('documents.show', $document)->with('status', 'Marked as checked against the original.');
    }

    public function unverify(Document $document): RedirectResponse
    {
        $document->forceFill(['verified_at' => null, 'verified_by' => null])->save();

        return to_route('documents.show', $document)->with('status', 'Verification removed.');
    }

    /** Only optional documents can be removed; required ones stay as Missing so the gap is visible. */
    public function destroy(Document $document): RedirectResponse
    {
        abort_if($document->definition()['required'], 403, 'Required documents cannot be removed. Upload a new copy instead.');

        $owner = $document->documentable;
        DB::transaction(function () use ($document) {
            $paths = $document->versions()->pluck('path');
            $document->forceFill(['current_version_id' => null])->save();
            $document->versions()->get()->each->delete();
            $document->delete();
            Storage::disk('local')->delete($paths->all());
        });

        return redirect($owner ? self::ownerUrl($owner) : route('documents.index'))->with('status', "{$document->label()} removed.");
    }

    public static function ownerUrl(Model $owner): string
    {
        return $owner instanceof Vehicle ? route('vehicles.show', $owner) : route('drivers.show', $owner);
    }

    /** @return array{number?: ?string, issued_on?: ?string, expires_on?: ?string, amount_minor?: ?int, notes?: ?string} */
    private function details(Request $request, Document $document): array
    {
        $definition = $document->definition();
        $fromDriver = $definition['from_driver'] ?? false;

        $data = $request->validate([
            'number' => ['nullable', 'string', 'max:64'],
            'issued_on' => ['nullable', 'date', 'before_or_equal:today'],
            'expires_on' => ['nullable', 'date', 'after_or_equal:issued_on'],
            'amount' => ['nullable', function (string $attribute, mixed $value, Closure $fail) {
                if (Money::toMinor(is_scalar($value) ? (string) $value : null) === null) {
                    $fail('Enter the amount in rupees, for example 18500.');
                }
            }],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['expires_on.after_or_equal' => 'The expiry date cannot be before the issue date.']);

        $details = ['issued_on' => $data['issued_on'] ?? null, 'notes' => $data['notes'] ?? null];
        if (! $fromDriver) {
            $details['number'] = $data['number'] ?? null;
            if ($definition['expires']) {
                $details['expires_on'] = $data['expires_on'] ?? null;
            }
        }
        if ($definition['amount'] ?? false) {
            $details['amount_minor'] = Money::toMinor($data['amount'] ?? null);
        }

        return $details;
    }
}
