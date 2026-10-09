<?php

namespace Mmoollllee\Cms\Support\Tenancy;

use Mmoollllee\Cms\Cms;
use Mmoollllee\Cms\Contracts\Tenant;

/**
 * Request-scoped holder for the resolved tenant (bound as a singleton).
 *
 * Set by the host-resolution middleware and read across the engine, models,
 * and views to scope queries and branding to the active tenant.
 */
class CurrentTenant
{
    public function __construct(
        protected ?Tenant $tenant = null,
    ) {}

    public function set(Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    /**
     * The tenant set for this request, else what the host app's resolver answers
     * ({@see Cms::resolveTenantUsing()}). Asked fresh each time: a panel request
     * may switch tenants, and the resolver is the host's cheap lookup.
     */
    public function get(): ?Tenant
    {
        if ($this->tenant !== null) {
            return $this->tenant;
        }

        $tenant = Cms::tenantResolver()?->__invoke();

        return $tenant instanceof Tenant ? $tenant : null;
    }

    public function forget(): void
    {
        $this->tenant = null;
    }
}
