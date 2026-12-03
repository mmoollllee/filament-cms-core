<?php

/*
 * A content type that always sits at the top of the tree. Its blueprint allows no
 * parent page, and the engine holds every writer to that — the form, code, an
 * import or a restored revision alike — where an empty allowedParentTypes() only
 * means "not constrained".
 */

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Validation\ValidationException;
use Mmoollllee\Cms\Contracts\ContentBlueprint;
use Mmoollllee\Cms\Contracts\SiteExtension;
use Mmoollllee\Cms\Sites\ConfiguredContentBlueprint;
use Mmoollllee\Cms\Sites\ContentBlueprintRegistry;
use Mmoollllee\Cms\Sites\SiteExtensionRegistry;
use Workbench\App\Models\Page;
use Workbench\App\Models\Project;

/** Registers one more content type beside the engine's defaults, as a site extension does. */
function registerContentType(ContentBlueprint $blueprint): void
{
    $extension = new class($blueprint) implements SiteExtension
    {
        public function __construct(private ContentBlueprint $blueprint) {}

        public function siteKey(): string
        {
            return 'test';
        }

        public function blueprints(): array
        {
            return [$this->blueprint];
        }

        public function resources(): array
        {
            return [];
        }
    };

    app()->instance(SiteExtensionRegistry::class, new class(app(), $extension) extends SiteExtensionRegistry
    {
        public function __construct(Application $app, private SiteExtension $extension)
        {
            parent::__construct($app);
        }

        public function forSite(?string $siteKey): array
        {
            return [...parent::forSite($siteKey), $this->extension];
        }
    });

    app()->forgetInstance(ContentBlueprintRegistry::class);
}

it('refuses a parent page to a type that allows none, whoever saves it', function (bool $allowsParent, bool $saved) {
    registerContentType(new class($allowsParent) extends ConfiguredContentBlueprint
    {
        protected string $key = 'test.chapter';

        protected string $label = 'Kapitel';

        protected string $defaultTemplate = 'content.page';

        public function __construct(bool $allowsParent)
        {
            $this->allowsParent = $allowsParent;
        }
    });

    $project = Project::query()->create(['name' => 'Baustelle Ulm']);
    $parent = Page::query()->create(['tenant_id' => $project->id, 'content_type' => 'default.page', 'title' => 'Projektinfo', 'path' => '/projektinfo']);

    $save = fn () => Page::query()->create(['tenant_id' => $project->id, 'content_type' => 'test.chapter', 'title' => 'Anfahrt', 'parent_id' => $parent->id]);

    if ($saved) {
        expect($save()->parent_id)->toBe($parent->id);
    } else {
        expect($save)->toThrow(ValidationException::class, '„Kapitel“ steht immer auf oberster Ebene.')
            ->and(Page::query()->where('content_type', 'test.chapter')->exists())->toBeFalse();
    }
})->with([
    'a type at the top of the tree' => [false, false],
    'a type that lists no parent types, unconstrained' => [true, true],
]);

it('refuses a blueprint that allows no parent page and lists parent types all the same', function () {
    registerContentType(new class extends ConfiguredContentBlueprint
    {
        protected string $key = 'test.contradiction';

        protected string $label = 'Widerspruch';

        protected string $defaultTemplate = 'content.page';

        protected bool $allowsParent = false;

        protected array $allowedParentTypes = ['default.page'];
    });

    expect(fn () => app(ContentBlueprintRegistry::class)->forSite(null))
        ->toThrow(LogicException::class, 'Content blueprint [test.contradiction] allows no parent page');
});
