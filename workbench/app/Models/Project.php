<?php

namespace Workbench\App\Models;

use Filament\Models\Contracts\HasName;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Mmoollllee\Cms\Contracts\Tenant;

/**
 * A host app's own tenant — a project, not a website: no domain resolution, no
 * branding, no filament-tenant-access. It answers membership and nothing else
 * the site layer would ask.
 */
class Project extends Model implements HasName, Tenant
{
    protected $table = 'tenants';

    protected $fillable = ['name', 'domain'];

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_user', 'tenant_id', 'user_id');
    }

    public function hasUser(?Authenticatable $user): bool
    {
        return $user !== null && $this->members()->whereKey($user->getAuthIdentifier())->exists();
    }

    public function getFilamentName(): string
    {
        return $this->name;
    }

    /** No site extension: the engine's default content types apply. */
    protected function siteKey(): Attribute
    {
        return Attribute::get(fn (): ?string => null);
    }
}
