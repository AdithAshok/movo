<?php

namespace App\Domain\Fleet\Http;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Fleet\Models\VehiclePhoto;
use App\Support\Images;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Vehicle photos live on the private disk and are only served through this controller. */
class VehiclePhotoController
{
    public function store(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $room = Vehicle::MAX_PHOTOS - $vehicle->photos()->count();
        $request->validate([
            'photos' => ['required', 'array', 'min:1', 'max:'.max($room, 0)],
            'photos.*' => ['image', 'mimes:jpeg,png,webp', 'max:10240', function (string $attribute, mixed $file, \Closure $fail) {
                if ($file instanceof UploadedFile && Images::tooLarge($file)) {
                    $fail('This photo is too large. Take it in the camera\'s normal mode (not 50 MP or higher).');
                }
            }],
        ], [
            'photos.max' => $room > 0 ? "You can add {$room} more photo(s); a vehicle keeps up to ".Vehicle::MAX_PHOTOS.'.' : 'This vehicle already has '.Vehicle::MAX_PHOTOS.' photos. Remove one first.',
            'photos.*.image' => 'Each file must be a photo (JPEG, PNG or WebP).',
            'photos.*.max' => 'Each photo must be under 10 MB.',
        ]);

        foreach ($request->file('photos') as $file) {
            [$path, $size] = Images::storeJpeg($file, "orgs/{$vehicle->organization_id}/vehicles/{$vehicle->id}");
            $vehicle->photos()->create(['path' => $path, 'size' => $size, 'uploaded_by' => $request->user()->id]);
        }

        return to_route('vehicles.show', $vehicle)->with('status', 'Photos added.');
    }

    public function show(Vehicle $vehicle, VehiclePhoto $photo): StreamedResponse
    {
        return Storage::disk('local')->response($photo->path, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    public function destroy(Vehicle $vehicle, VehiclePhoto $photo): RedirectResponse
    {
        Storage::disk('local')->delete($photo->path);
        $photo->delete();

        return to_route('vehicles.show', $vehicle)->with('status', 'Photo removed.');
    }
}
