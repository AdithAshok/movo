<?php

namespace App\Domain\Tenancy;

use App\Domain\Tenancy\Models\Organization;
use App\Support\Images;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * The business's own logo, printed on its quotes, invoices, duty slips and reports (never MOVO's).
 * Re-encoded as PNG (transparency kept, metadata dropped) on the private disk; the path lives in
 * the organisation settings.
 */
final class Logo
{
    public const MAX_EDGE = 600;   // ~5 cm at 300 dpi: sharp in print, small enough to embed in every PDF

    public static function path(Organization $organization): ?string
    {
        $path = $organization->settings['logo_path'] ?? null;

        return $path && Storage::disk('local')->exists($path) ? $path : null;
    }

    public static function store(Organization $organization, UploadedFile $file): void
    {
        [$path] = Images::storePng($file, "orgs/{$organization->id}/branding", self::MAX_EDGE);
        $old = $organization->settings['logo_path'] ?? null;
        $organization->update(['settings' => [...($organization->settings ?? []), 'logo_path' => $path]]);
        if ($old) {
            Storage::disk('local')->delete($old);
        }
    }

    public static function remove(Organization $organization): void
    {
        $settings = $organization->settings ?? [];
        if ($old = $settings['logo_path'] ?? null) {
            Storage::disk('local')->delete($old);
        }
        unset($settings['logo_path']);
        $organization->update(['settings' => $settings]);
    }

    /** For PDFs: dompdf embeds a data URI without touching the network or the public disk. */
    public static function dataUri(Organization $organization): ?string
    {
        $path = self::path($organization);

        return $path ? 'data:image/png;base64,'.base64_encode((string) Storage::disk('local')->get($path)) : null;
    }
}
