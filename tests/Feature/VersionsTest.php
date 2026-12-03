<?php

/*
 * A page's versions follow the way its model deletes: a hard delete takes them
 * along, a host's soft delete keeps them until the row is force-deleted.
 */

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Overtrue\LaravelVersionable\Version;
use Workbench\App\Models\Page;
use Workbench\App\Models\Project;

/** A host's content model that moves deleted pages to the trash. */
class TrashablePage extends Page
{
    use SoftDeletes;
}

/**
 * @param  class-string<Page>  $model
 */
function pageWithTwoVersions(string $model): Page
{
    $project = Project::query()->create(['name' => 'Baustelle Ulm']);
    $page = $model::query()->create(['tenant_id' => $project->id, 'content_type' => 'default.page', 'title' => 'Projektinfo', 'path' => '/projektinfo']);
    $page->update(['title' => 'Projektinformationen']);

    expect($page->versions()->count())->toBe(2);

    return $page;
}

it('removes the versions of a page that is deleted', function () {
    pageWithTwoVersions(Page::class)->delete();

    expect(Version::withTrashed()->count())->toBe(0);
});

it('keeps the versions of a trashed page for its restore', function () {
    Schema::table('contents', fn (Blueprint $table) => $table->softDeletes());
    $page = pageWithTwoVersions(TrashablePage::class);

    $page->delete();

    expect(Version::query()->count())->toBe(2);

    $page->restore();

    expect($page->versions()->count())->toBe(2);
});

it('removes the versions of a trashed page once it is force-deleted', function () {
    Schema::table('contents', fn (Blueprint $table) => $table->softDeletes());
    $page = pageWithTwoVersions(TrashablePage::class);
    $page->delete();

    $page->forceDelete();

    expect(Version::withTrashed()->count())->toBe(0);
});
