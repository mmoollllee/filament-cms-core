<?php

/*
 * The engine's schema ships publish-only, under the tag filament-cms publishes the
 * site layer's schema under too. The two reference each other both ways (contents →
 * tenants, redirects → contents), and only the files' own dates order them into one
 * working sequence: renamed to the day of publishing, each package's files would run
 * as a block, one wholly before the other.
 */

use Illuminate\Support\Facades\File;

it('publishes the schema under its own file names, and none again on a later run', function () {
    $shipped = array_map('basename', File::glob(__DIR__.'/../../database/migrations/*.php'));
    $before = File::glob(database_path('migrations/*.php'));

    try {
        $this->artisan('vendor:publish', ['--tag' => 'cms-migrations'])->assertSuccessful();
        $published = array_values(array_diff(File::glob(database_path('migrations/*.php')), $before));
        $this->travel(1)->minute();
        $this->artisan('vendor:publish', ['--tag' => 'cms-migrations'])->assertSuccessful();
        $publishedAgain = array_values(array_diff(File::glob(database_path('migrations/*.php')), $before, $published));

        expect(array_map('basename', $published))->toBe($shipped)
            ->and($publishedAgain)->toBe([]);
    } finally {
        // The testbench skeleton is shared by every test: published files would
        // join each later migrate run.
        File::delete(array_diff(File::glob(database_path('migrations/*.php')), $before));
    }
});
