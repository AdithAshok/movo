<?php

namespace App\Support;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Re-encodes uploaded photos with GD: fixes phone rotation, limits the size and drops all
 * metadata (EXIF often holds the GPS location where the photo was taken).
 */
final class Images
{
    public const MAX_EDGE = 1600;

    /** GD holds ~5 bytes per pixel while decoding; 25 MP ≈ 125 MB. Phone "50 MP modes" are refused. */
    public const MAX_PIXELS = 25_000_000;

    public static function tooLarge(UploadedFile $file): bool
    {
        [$width, $height] = @getimagesize($file->getRealPath()) ?: [0, 0];

        return $width * $height > self::MAX_PIXELS;
    }

    /**
     * Store as JPEG on the private disk under $directory.
     *
     * @return array{0: string, 1: int} [path, bytes]
     */
    public static function storeJpeg(UploadedFile $file, string $directory, int $maxEdge = self::MAX_EDGE): array
    {
        return self::store($file, $directory, $maxEdge, 'jpeg');
    }

    /**
     * Store as PNG, keeping transparency (for logos).
     *
     * @return array{0: string, 1: int} [path, bytes]
     */
    public static function storePng(UploadedFile $file, string $directory, int $maxEdge): array
    {
        return self::store($file, $directory, $maxEdge, 'png');
    }

    /** @return array{0: string, 1: int} */
    private static function store(UploadedFile $file, string $directory, int $maxEdge, string $format): array
    {
        if (self::tooLarge($file)) {
            throw new RuntimeException('Image has more than '.(self::MAX_PIXELS / 1_000_000).' megapixels.');
        }

        // Decoding needs more than PHP's usual 128 MB; raise the limit only while processing this photo.
        $previousLimit = ini_get('memory_limit');
        ini_set('memory_limit', '512M');

        try {
            return self::encode($file, $directory, $maxEdge, $format);
        } finally {
            ini_set('memory_limit', (string) $previousLimit);
        }
    }

    /** @return array{0: string, 1: int} */
    private static function encode(UploadedFile $file, string $directory, int $maxEdge, string $format): array
    {
        $image = match ($file->getMimeType()) {
            'image/jpeg' => imagecreatefromjpeg($file->getRealPath()),
            'image/png' => imagecreatefrompng($file->getRealPath()),
            'image/webp' => imagecreatefromwebp($file->getRealPath()),
            default => false,
        };
        if (! $image instanceof GdImage) {
            throw new RuntimeException('Unsupported or damaged image.');
        }

        $image = self::orient($image, $file);
        $width = imagesx($image);
        $height = imagesy($image);
        if (max($width, $height) > $maxEdge) {
            $scale = $maxEdge / max($width, $height);
            // Resample onto a transparent canvas: imagescale() can turn transparent logo backgrounds black.
            $scaled = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
            imagealphablending($scaled, false);
            imagesavealpha($scaled, true);
            imagefill($scaled, 0, 0, (int) imagecolorallocatealpha($scaled, 255, 255, 255, 127));
            imagecopyresampled($scaled, $image, 0, 0, 0, 0, imagesx($scaled), imagesy($scaled), $width, $height);
            $image = $scaled;
        }

        ob_start();
        if ($format === 'png') {
            imagealphablending($image, false);
            imagesavealpha($image, true);
            imagepng($image, null, 9);
        } else {
            imagejpeg($image, null, 82);
        }
        $bytes = (string) ob_get_clean();

        $path = trim($directory, '/').'/'.Str::uuid().($format === 'png' ? '.png' : '.jpg');
        Storage::disk('local')->put($path, $bytes);

        return [$path, strlen($bytes)];
    }

    /** Apply the EXIF orientation phones use instead of rotating the pixels. */
    private static function orient(GdImage $image, UploadedFile $file): GdImage
    {
        if ($file->getMimeType() !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return $image;
        }

        $orientation = @exif_read_data($file->getRealPath())['Orientation'] ?? 1;

        return match ($orientation) {
            3 => imagerotate($image, 180, 0) ?: $image,
            6 => imagerotate($image, -90, 0) ?: $image,
            8 => imagerotate($image, 90, 0) ?: $image,
            default => $image,
        };
    }
}
