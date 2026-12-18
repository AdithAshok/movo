<?php

namespace App\Domain\Tenancy;

use App\Domain\Tenancy\Models\Organization;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Context;

/**
 * The organisation the current request or job works in.
 * Stored in Laravel Context so queued jobs dispatched from a request inherit it.
 */
final class CurrentOrganization
{
    private ?Organization $organization = null;

    public function set(?Organization $organization): void
    {
        $this->organization = $organization;
        $organization
            ? Context::add('organization_id', $organization->id)
            : Context::forget('organization_id');

        // Roles and permissions are per organisation (spatie "teams"); drop roles loaded for another one.
        setPermissionsTeamId($organization?->id);
        auth()->user()?->unsetRelation('roles')->unsetRelation('permissions');
    }

    public function id(): ?int
    {
        return $this->organization->id ?? Context::get('organization_id');
    }

    public function get(): ?Organization
    {
        $id = $this->id();

        return $this->organization = $this->organization?->id === $id ? $this->organization : ($id ? Organization::find($id) : null);
    }

    /** Today's date where the organisation is (expiry dates, reminders, business dates). */
    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->get()->timezone ?? config('app.timezone'))->startOfDay();
    }

    /** Fail closed: tenant data is never read or written without an organisation. */
    public function require(): int
    {
        return $this->id() ?? throw new MissingOrganizationContext('No current organisation: tenant data cannot be accessed.');
    }

    /**
     * Run code as another organisation (sign-up, scheduled jobs, seeders), then restore the previous one.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function runAs(Organization $organization, Closure $callback): mixed
    {
        $previous = $this->get();
        $this->set($organization);

        try {
            return $callback();
        } finally {
            $this->set($previous);
        }
    }
}
