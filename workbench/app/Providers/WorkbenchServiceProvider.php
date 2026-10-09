<?php

namespace Workbench\App\Providers;

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Mmoollllee\Cms\Cms;
use Mmoollllee\Cms\Contracts\Tenant;
use Workbench\App\Models\Page;
use Workbench\App\Models\Project;
use Workbench\App\Models\User;
use Workbench\App\Policies\PagePolicy;

/**
 * A host app that embeds the content engine without the site layer: its own
 * project model and users, tenancy by id in a panel of its own, its own policy,
 * abilities, frontend and preview. Everything the site layer would answer, the
 * host answers here.
 */
class WorkbenchServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        Cms::useContentModel(Page::class);
        Cms::useTenantModel(Project::class);
        Cms::useUserModel(User::class);

        // The panel's tenant is the engine's tenant.
        Cms::resolveTenantUsing(fn (): ?Model => Filament::getTenant());

        // Pages live on the project's own domain.
        Cms::resolveFrontendUrlUsing(function (string $path, array $query, ?Tenant $project): ?string {
            if (! $project instanceof Project || blank($project->domain)) {
                return null;
            }

            unset($query['preview']);

            return 'https://'.$project->domain.$path.($query === [] ? '' : '?'.http_build_query($query));
        });

        // A preview link of the host's own making.
        Cms::resolvePreviewUrlUsing(fn (Model $page, string $path): string => 'https://preview.example'.$path.'?page='.$page->getKey());
    }

    public function boot(): void
    {
        config(['versionable.user_model' => User::class]);

        Gate::policy(Page::class, PagePolicy::class);

        $staff = fn (User $user): bool => $user->is_staff;
        Gate::define(Cms::ABILITY_ADMINISTER_ALL, $staff);
        Gate::define(Cms::ABILITY_MANAGE_LAYOUT_PRESETS, $staff);
        Gate::define(Cms::ABILITY_EDIT_HTML, $staff);
    }
}
