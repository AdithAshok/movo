<?php

namespace App\Domain\Tenancy\Http;

use App\Domain\Tenancy\CurrentOrganization;
use App\Domain\Tenancy\Models\Organization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the organisation for a signed-in request from the session, falling back to the
 * user's first active membership. Membership is re-checked on every request, so removing
 * someone from an organisation takes effect immediately.
 */
class SetCurrentOrganization
{
    public const SESSION_KEY = 'current_organization_id';

    public function __construct(private CurrentOrganization $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user) {
            $memberships = $user->organizations()->wherePivot('status', 'active')->where('organizations.status', 'active')->orderBy('organizations.name');
            $organization = $memberships->clone()->find($request->session()->get(self::SESSION_KEY))
                ?? $memberships->first();

            abort_unless($organization instanceof Organization, 403, 'Your account is not active in any organisation. Ask the business owner to add you.');

            $request->session()->put(self::SESSION_KEY, $organization->id);
            $this->current->set($organization);
        }

        return $next($request);
    }
}
