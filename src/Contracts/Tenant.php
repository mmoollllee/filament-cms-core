<?php

namespace Mmoollllee\Cms\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * What the content engine needs from the tenant its content belongs to.
 *
 * Any Eloquent model the host app registers (Cms::useTenantModel()) that answers
 * membership. By convention the engine also reads two attributes, which an
 * accessor may provide: the key, and `site_key` — which site extension's content
 * types and templates apply (null: the defaults only).
 *
 * The site layer (mmoollllee/filament-cms) extends this into its full tenant
 * contract with branding, settings and memberships (SiteTenant).
 */
interface Tenant
{
    /** Whether the user belongs to this tenant — may see its drafts and edit its content. */
    public function hasUser(?Authenticatable $user): bool;
}
