<?php

/*
 * The content engine inside a host app that owns its tenancy, users, panels,
 * policies and frontend — no site layer installed (workbench/). Everything the
 * site layer would answer, the host answers through the engine's seams.
 */

use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Schema;
use Filament\Support\Components\ViewComponent;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Livewire;
use Mmoollllee\Cms\Cms;
use Mmoollllee\Cms\Contracts\AddressReservations;
use Mmoollllee\Cms\Filament\Resources\Contents\Pages\CreateContent;
use Mmoollllee\Cms\Filament\Resources\Contents\Pages\EditContent;
use Mmoollllee\Cms\Filament\Resources\Contents\Pages\ListContents;
use Mmoollllee\Cms\Filament\RichEditor\LinkPickerPlugin;
use Mmoollllee\Cms\Support\CacheKeys;
use Mmoollllee\Cms\Support\Content\Blocks\text\TextBlock;
use Mmoollllee\Cms\Support\Routing\NoAddressReservations;
use Mmoollllee\Cms\Support\TenantCache;
use Mmoollllee\Cms\Tiptap\Marks\LinkPicker;
use Workbench\App\Models\Page;
use Workbench\App\Models\Project;
use Workbench\App\Models\User;

it('leaves the host its default panel and administers content in the panel of the plugin', function () {
    expect(Filament::getDefaultPanel()->getId())->toBe('admin')
        ->and(Cms::panelPath())->toBe('projects')
        ->and(app(AddressReservations::class))->toBeInstanceOf(NoAddressReservations::class);
});

it('lists the pages of the member\'s project only', function () {
    [, $project] = signInToProject();
    $own = Page::query()->create(['tenant_id' => $project->id, 'content_type' => 'default.page', 'title' => 'Projektinfo', 'path' => '/projektinfo']);
    $other = Page::query()->create(['tenant_id' => Project::query()->create(['name' => 'Andere'])->id, 'content_type' => 'default.page', 'title' => 'Fremd', 'path' => '/fremd']);

    Livewire::test(ListContents::class)
        ->assertCanSeeTableRecords([$own])
        ->assertCanNotSeeTableRecords([$other]);
});

it('creates a page in the project the panel is on', function () {
    [, $project] = signInToProject();

    Livewire::test(CreateContent::class)
        ->fillForm(['content_type' => 'default.page', 'title' => 'Projektinfo', 'path' => '/projektinfo'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Page::query()->sole()->only(['tenant_id', 'path']))->toBe(['tenant_id' => $project->id, 'path' => '/projektinfo']);
});

it('does not open a page of another project', function () {
    signInToProject();
    $foreign = Page::query()->create(['tenant_id' => Project::query()->create(['name' => 'Andere'])->id, 'content_type' => 'default.page', 'title' => 'Fremd', 'path' => '/fremd']);

    Livewire::test(EditContent::class, ['record' => $foreign->getRouteKey()])
        ->assertNotFound();
});

it('lets the host decide who may see a project\'s unpublished content', function (bool $staff, bool $member, bool $mayEdit) {
    $project = Project::query()->create(['name' => 'Baustelle Ulm']);
    $user = User::query()->create(['name' => 'U', 'email' => uniqid().'@example.test', 'password' => 'x', 'is_staff' => $staff]);

    if ($member) {
        $project->members()->attach($user);
    }

    expect(Cms::mayEditContentOf($project, $user))->toBe($mayEdit);
})->with([
    'member' => [false, true, true],
    'staff' => [true, false, true],
    'neither' => [false, false, false],
]);

it('offers the HTML tab to whom the host lets edit HTML', function (bool $staff, string $component) {
    signInToProject(staff: $staff);

    $editor = (new class extends TextBlock
    {
        public static function editorComponent(): object
        {
            return static::richEditorWithSource();
        }
    })::editorComponent();

    expect($editor)->toBeInstanceOf($component);
})->with([
    'staff' => [true, Tabs::class],
    'member' => [false, RichEditor::class],
]);

it('applies the engine\'s editor to the RichEditors of its own panel only', function (string $panel, bool $configured) {
    signInToProject();
    $livewire = Livewire::test(ListContents::class)->instance();
    Filament::setCurrentPanel(Filament::getPanel($panel));

    $toolbar = collect(RichEditor::make('body')->container(Schema::make($livewire))->getToolbarButtons())->flatten();

    expect($toolbar->contains('linkPicker'))->toBe($configured);
})->with([
    'the project panel' => ['projects', true],
    'the host\'s own panel' => ['admin', false],
]);

it('gives the picker\'s link mark to the editors that take the picker only', function (bool $picker) {
    $renderer = RichContentRenderer::make()->plugins($picker ? [LinkPickerPlugin::make()] : []);

    $links = array_values(array_filter(
        $renderer->getEditor()->schema->marks,
        fn (object $mark): bool => $mark::$name === 'link',
    ));

    // One link mark either way: a second one would nest the anchors.
    expect($links)->toHaveCount(1)
        ->and($links[0] instanceof LinkPicker)->toBe($picker);
})->with([
    'an editor with the picker' => [true],
    'the host\'s other editors and renders' => [false],
]);

it('keeps the source view to whom the host lets edit HTML', function (bool $staff) {
    signInToProject(staff: $staff);
    $livewire = Livewire::test(ListContents::class)->instance();

    $toolbar = collect(RichEditor::make('body')->container(Schema::make($livewire))->getToolbarButtons())->flatten();

    expect($toolbar->contains('sourceCode'))->toBe($staff);
})->with(['staff' => [true], 'member' => [false]]);

it('links a page to the frontend the host names', function () {
    [, $project] = signInToProject();
    $page = Page::query()->create(['tenant_id' => $project->id, 'content_type' => 'default.page', 'title' => 'Projektinfo', 'path' => '/projektinfo']);

    Livewire::test(ListContents::class)
        ->assertActionHasUrl(TestAction::make('open')->table($page), 'https://ulm.example/projektinfo');
});

it('links a page to its own project\'s frontend from another project\'s request', function (bool $hiddenByHost) {
    [, $project] = signInToProject();
    $page = Page::query()->create(['tenant_id' => $project->id, 'content_type' => 'default.page', 'title' => 'Projektinfo', 'path' => '/projektinfo']);

    signInToProject(project: Project::query()->create(['name' => 'Baustelle Augsburg', 'domain' => 'augsburg.example']));

    if ($hiddenByHost) {
        // A host's list scope (trashed projects, other users' ones): the page keeps its project.
        Project::addGlobalScope('listed', fn (Builder $query) => $query->whereKeyNot($project->id));
    }

    expect(Page::query()->find($page->id)->getFrontendUrl())->toBe('https://ulm.example/projektinfo');
})->with([
    'a project the host lists' => [false],
    'a project the host\'s scopes hide' => [true],
]);

it('opens the preview the host builds', function () {
    [, $project] = signInToProject();
    $page = Page::query()->create(['tenant_id' => $project->id, 'content_type' => 'default.page', 'title' => 'Projektinfo', 'path' => '/projektinfo']);

    $page_ = Livewire::test(EditContent::class, ['record' => $page->getRouteKey()])->instance();
    $previewUrl = (fn (): ?string => $this->previewUrl())->call($page_);

    expect($previewUrl)->toBe('https://preview.example/projektinfo?page='.$page->id);
});

it('drops the cached page when it changes', function () {
    [, $project] = signInToProject();
    $page = Page::query()->create(['tenant_id' => $project->id, 'content_type' => 'default.page', 'title' => 'Projektinfo', 'path' => '/projektinfo']);
    $key = CacheKeys::content($project->id, '/projektinfo');
    app(TenantCache::class)->put($project->id, $key, 'stale');

    $page->update(['title' => 'Projektinformationen']);

    // The project moved to a new cache generation: what was cached before reads as a miss.
    expect(app(TenantCache::class)->get($project->id, $key, 'miss'))->toBe('miss');
});

it('renders the engine\'s block builder with the vendored picker in the host\'s panel', function () {
    [, $project] = signInToProject();
    $page = Page::query()->create(['tenant_id' => $project->id, 'content_type' => 'default.page', 'title' => 'Projektinfo', 'path' => '/projektinfo']);

    Livewire::test(EditContent::class, ['record' => $page->getRouteKey()])
        ->assertOk()
        ->assertSee('Block hinzufügen')
        ->assertSee('Aus Zwischenablage')
        ->assertSeeHtml('FilamentBuilderExtensions?.paste($wire')
        ->assertDontSeeHtml('fi-fo-builder-block-picker-search-ctn');
});

it('styles the engine\'s builders only, never the host\'s own', function () {
    [, $project] = signInToProject();
    $page = Page::query()->create(['tenant_id' => $project->id, 'content_type' => 'default.page', 'title' => 'Projektinfo', 'path' => '/projektinfo']);

    // Every panel loads builder.css: a rule on Filament's builder classes outside the
    // engine's marker would restyle every Builder of the host app as well.
    $css = preg_replace('#/\*.*?\*/#s', '', file_get_contents(__DIR__.'/../../resources/css/builder.css'));
    preg_match_all('/([^{}]+)\{/', $css, $preludes);

    $selectors = collect($preludes[1])
        ->flatMap(fn (string $prelude): array => explode(',', $prelude))
        ->map(fn (string $selector): string => trim($selector))
        ->filter(fn (string $selector): bool => str_contains($selector, 'fi-fo-builder'))
        ->values()
        ->all();

    Livewire::test(EditContent::class, ['record' => $page->getRouteKey()])
        ->assertSeeHtml('fi-cms-builder');

    expect($selectors)->not->toBeEmpty()
        ->each->toMatch('/^(\.dark )?:where\(\.fi-cms-builder\) /');
});

it('leaves the host\'s own builders to Filament\'s rendering', function () {
    // Since 5.12 Filament renders every Builder through a view it finds in front of the
    // `filament-forms` namespace's own path; the engine's views must not be one, or a
    // host's own builders would render through them.
    expect(ViewComponent::hasPublishedEmbeddedViewOverride('filament-forms::components.builder'))->toBeFalse()
        ->and(ViewComponent::hasPublishedEmbeddedViewOverride('filament-forms::components.builder.block-picker'))->toBeFalse();
});
