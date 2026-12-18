<?php

namespace App\Domain\Telemetry\Http;

use App\Domain\Operations\Models\Duty;
use App\Domain\Telemetry\Models\TripShare;
use App\Domain\Telemetry\TripShares;
use App\Domain\Tenancy\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Office side of live-location links (make, turn off) and the public page passengers open. */
class TripShareController
{
    public function __construct(private CurrentOrganization $current) {}

    public function store(Request $request, Duty $duty): RedirectResponse
    {
        $url = TripShares::create($duty, $request->boolean('show_driver_phone'), $request->user());

        return to_route('duties.show', $duty)->with('share_url', $url)->with('status', 'Live location link made. Copy it now: MOVO shows it only once.');
    }

    public function destroy(Duty $duty): RedirectResponse
    {
        $count = TripShares::revoke($duty);

        return to_route('duties.show', $duty)->with('status', $count ? 'Live location sharing turned off. The links no longer show the vehicle.' : 'No link was on.');
    }

    /** Public: no sign-in, the token is the credential. */
    public function show(string $token): Response
    {
        $share = TripShares::find($token) ?? abort(404);

        $html = $this->current->runAs($share->organization, function () use ($share) {
            TripShare::whereKey($share->id)->toBase()->increment('view_count', 1, ['last_viewed_at' => now()]);
            $share->load(['duty.vehicle', 'duty.driver', 'duty.booking']);

            return view('track.show', ['share' => $share, 'organization' => $share->organization, ...TripShares::track($share)])->render();
        });

        return response($html)->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /** Public: what the page refreshes every 30 seconds. */
    public function data(string $token): JsonResponse
    {
        $share = TripShares::find($token) ?? abort(404);

        return $this->current->runAs($share->organization, function () use ($share) {
            $share->load(['duty.vehicle']);
            $track = TripShares::track($share);

            return response()->json([
                'state' => $track['state'],
                'points' => $track['points'],
                'summary' => view('track._summary', ['share' => $share, ...$track])->render(),
            ])->header('X-Robots-Tag', 'noindex, nofollow');
        });
    }
}
