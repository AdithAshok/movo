<?php

namespace App\Domain\Telemetry\Http;

use App\Domain\Telemetry\PhoneTracking;
use App\Domain\Tenancy\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Positions from the MOVO Android app during a duty. The Bearer code is the credential (one duty only);
 * 410 Gone tells the app to stop: the duty ended, consent was withdrawn or a newer code replaced this one.
 */
class PhonePositionController
{
    public function __construct(private CurrentOrganization $current) {}

    public function store(Request $request): JsonResponse
    {
        $duty = $request->bearerToken() ? PhoneTracking::dutyFor($request->bearerToken()) : null;
        if (! $duty) {
            return response()->json(['stop' => true], 410);
        }
        $data = $request->validate([
            'fixes' => ['present', 'array', 'max:500'],
            'fixes.*.t' => ['required', 'integer'],
            'fixes.*.lat' => ['required', 'numeric', 'between:-90,90'],
            'fixes.*.lng' => ['required', 'numeric', 'between:-180,180'],
            'fixes.*.acc' => ['required', 'numeric', 'min:0'],
            'fixes.*.spd' => ['nullable', 'numeric', 'min:0'],
            'fixes.*.hdg' => ['nullable', 'numeric'],
        ]);

        $stored = $this->current->runAs($duty->organization, fn () => PhoneTracking::store($duty, $data['fixes']));

        return response()->json(['stored' => $stored, 'duty' => $duty->number]);
    }
}
