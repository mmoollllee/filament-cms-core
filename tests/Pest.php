<?php

use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mmoollllee\Cms\Tests\TestCase;
use Workbench\App\Models\Project;
use Workbench\App\Models\User;

uses(TestCase::class, RefreshDatabase::class)->in('Feature');

/**
 * A member of a fresh project (or staff), signed in to the project panel with
 * that project as its tenant.
 *
 * @return array{0: User, 1: Project}
 */
function signInToProject(bool $staff = false, ?Project $project = null): array
{
    $project ??= Project::query()->create(['name' => 'Baustelle Ulm', 'domain' => 'ulm.example']);
    $user = User::query()->create([
        'name' => $staff ? 'Staff' : 'Member',
        'email' => ($staff ? 'staff' : 'member').uniqid().'@example.test',
        'password' => 'secret',
        'is_staff' => $staff,
    ]);

    if (! $staff) {
        $project->members()->attach($user);
    }

    test()->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('projects'));
    Filament::setTenant($project, isQuiet: true);

    return [$user, $project];
}
