<?php

namespace Workbench\App\Providers\Filament;

use Filament\Panel;
use Filament\PanelProvider;
use Mmoollllee\Cms\Filament\CmsPlugin;
use Workbench\App\Models\Project;

/**
 * The host's project panel: tenancy by id, the content engine as a plugin.
 */
class ProjectsPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('projects')
            ->path('projects')
            // The engine's content belongs to its tenant through `tenant()`.
            ->tenant(Project::class, ownershipRelationship: 'tenant')
            ->plugin(CmsPlugin::make());
    }
}
