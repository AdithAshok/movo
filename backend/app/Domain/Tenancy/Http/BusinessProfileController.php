<?php

namespace App\Domain\Tenancy\Http;

use App\Domain\Audit\Audit;
use App\Domain\Identity\Phone;
use App\Domain\Parties\Gstin;
use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Logo;
use App\Support\Images;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Settings > Business profile: what quotes and invoices print about the business. */
class BusinessProfileController
{
    public function __construct(private CurrentOrganization $current) {}

    public function edit(): View
    {
        return view('settings.business', ['organization' => $this->current->get()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $organization = $this->current->get();
        $phone = Phone::normalize($request->input('phone'));
        $gstin = Gstin::normalize($request->input('gstin')) ?: null;
        $request->merge(['gstin' => $gstin]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'phone' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail) use ($phone) {
                if ($phone === null) {
                    $fail('Enter a 10-digit Indian mobile number.');
                }
            }],
            'email' => ['nullable', 'email', 'max:255'],
            'state_code' => ['required', Rule::in(array_keys(config('india.states')))],
            'gstin' => ['nullable', function (string $attribute, mixed $value, Closure $fail) use ($gstin) {
                if (! Gstin::isValid((string) $gstin)) {
                    $fail('This GSTIN is not valid. Check it against the GST certificate.');
                }
            }],
            'gst_registered' => ['boolean'],
        ]);

        $data['phone'] = $phone;
        $data['email'] = isset($data['email']) ? Str::lower($data['email']) : null;
        $data['gst_registered'] = $request->boolean('gst_registered') && $gstin !== null;
        if ($gstin) {
            $data['state_code'] = Gstin::stateCode($gstin);
        }

        // Organisations are created before any organisation context exists, so they cannot use the
        // Audited trait; the profile change is recorded here instead.
        $before = $organization->only(array_keys($data));
        $organization->update($data);
        if ($changes = Audit::diff($before, $organization->only(array_keys($data)))) {
            Audit::record($organization, 'updated', 'Business profile', $changes);
        }

        return to_route('settings.business')->with('status', 'Business profile saved.');
    }

    public function uploadLogo(Request $request): RedirectResponse
    {
        $request->validate([
            'logo' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:min_width=64,min_height=32', function (string $attribute, mixed $file, Closure $fail) {
                if ($file instanceof UploadedFile && Images::tooLarge($file)) {
                    $fail('This image is too large. Use a smaller version of the logo.');
                }
            }],
        ], [
            'logo.mimes' => 'Upload the logo as PNG (best, keeps a transparent background), JPG or WebP.',
            'logo.max' => 'The logo must be under 2 MB.',
            'logo.dimensions' => 'The logo is too small to print clearly; use one at least 64 pixels wide.',
        ]);
        $organization = $this->current->get();
        $had = Logo::path($organization) !== null;
        Logo::store($organization, $request->file('logo'));
        Audit::record($organization, 'updated', $had ? 'Logo replaced' : 'Logo added');

        return to_route('settings.business')->with('status', 'Logo saved. It now appears on quotes, invoices, duty slips and reports.');
    }

    public function removeLogo(): RedirectResponse
    {
        $organization = $this->current->get();
        Logo::remove($organization);
        Audit::record($organization, 'updated', 'Logo removed');

        return to_route('settings.business')->with('status', 'Logo removed.');
    }

    public function logo(): StreamedResponse
    {
        $path = Logo::path($this->current->get());
        abort_if($path === null, 404);

        return Storage::disk('local')->response($path, 'logo.png', ['Cache-Control' => 'private, max-age=3600']);
    }
}
