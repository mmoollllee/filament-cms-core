<?php

namespace Workbench\App\Policies;

use Filament\Facades\Filament;
use Workbench\App\Models\Page;
use Workbench\App\Models\Project;
use Workbench\App\Models\User;

/**
 * The host decides who edits content: staff everywhere, members in their projects.
 */
class PagePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->mayEdit($user, Filament::getTenant());
    }

    public function create(User $user): bool
    {
        return $this->mayEdit($user, Filament::getTenant());
    }

    public function view(User $user, Page $page): bool
    {
        return $this->mayEdit($user, $page->tenant);
    }

    public function update(User $user, Page $page): bool
    {
        return $this->mayEdit($user, $page->tenant);
    }

    public function delete(User $user, Page $page): bool
    {
        return $this->mayEdit($user, $page->tenant);
    }

    public function deleteAny(User $user): bool
    {
        return $this->mayEdit($user, Filament::getTenant());
    }

    public function reorder(User $user): bool
    {
        return $this->mayEdit($user, Filament::getTenant());
    }

    protected function mayEdit(User $user, mixed $project): bool
    {
        return $user->is_staff || ($project instanceof Project && $project->hasUser($user));
    }
}
