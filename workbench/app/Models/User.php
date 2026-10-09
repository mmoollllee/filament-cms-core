<?php

namespace Workbench\App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Collection;

/**
 * The host app's user: members of projects, and staff who administer all of
 * them. No CMS contract, no CMS roles.
 */
class User extends Authenticatable implements FilamentUser, HasTenants
{
    protected $fillable = ['name', 'email', 'password', 'is_staff'];

    protected function casts(): array
    {
        return [
            'is_staff' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_user', 'user_id', 'tenant_id');
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }

    public function getTenants(Panel $panel): Collection
    {
        return $this->is_staff ? Project::all() : $this->projects;
    }

    public function canAccessTenant(Model $tenant): bool
    {
        return $this->is_staff || $this->projects()->whereKey($tenant->getKey())->exists();
    }
}
