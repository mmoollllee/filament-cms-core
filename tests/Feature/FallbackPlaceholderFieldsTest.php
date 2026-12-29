<?php

/*
 * A default or an inherited value stands in an empty field as its placeholder, never as a
 * value filled in (`fallbackPlaceholder()` of mmoollllee/filament-fallback-placeholder).
 * The field is saved empty, and the place that uses the value falls back to it. A text
 * field is marked, so the right arrow key takes the placeholder over; a select names the
 * option that applies.
 */

use BladeUI\Icons\Factory as IconFactory;
use Dom\HTMLDocument;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Schemas\Schema;
use Illuminate\Support\Js;
use Livewire\Livewire;
use Mmoollllee\Cms\Cms;
use Mmoollllee\Cms\Contracts\HasSeoDefaults;
use Mmoollllee\Cms\Fields\LinkFields;
use Mmoollllee\Cms\Fields\PageHeaderFields;
use Mmoollllee\Cms\Fields\SeoFields;
use Mmoollllee\Cms\Filament\Resources\Contents\Pages\CreateContent;
use Mmoollllee\Cms\Filament\Resources\Contents\Pages\EditContent;
use Mmoollllee\Cms\Filament\RichEditor\Blocks\ButtonGroupBlock;
use Mmoollllee\Cms\Support\Content\Blocks\media\MediaBlock;
use Mmoollllee\Cms\Support\Tenancy\CurrentTenant;
use Mmoollllee\FilamentFallbackPlaceholder\FallbackPlaceholder;
use Workbench\App\Models\Page;
use Workbench\App\Models\Project;

/**
 * The fields of a form that holds `$state`, hidden ones included, by their state path.
 *
 * @param  array<string, mixed>  $state
 * @return array<string, Field>
 */
function fieldsOfEngineForm(Schema $schema, array $state = []): array
{
    $schema->rawState($state);

    return $schema->getFlatFields(withHidden: true);
}

/** A form of the engine's own page, as the resource builds it. */
function engineForm(): Schema
{
    return Schema::make(app(CreateContent::class))->statePath('data');
}

function isMarkedForTheKey(Field $field): bool
{
    return ($field->getExtraInputAttributes()[FallbackPlaceholder::ATTRIBUTE] ?? false) === true;
}

/** A tenant of the site layer's kind: it knows what its pages fall back to in the head. */
function projectWithSeoDefaults(): Project
{
    return new class extends Project implements HasSeoDefaults
    {
        public function frontendTitleForValues(?string $title, ?string $path): string
        {
            return "{$title} ({$path}) – Baustelle Ulm";
        }

        public function resolvedDefaultSeoDescription(): ?string
        {
            return 'Alles zur Baustelle in Ulm.';
        }
    };
}

it('shows the page title in the title of the page header and marks it for the key', function () {
    $fields = fieldsOfEngineForm(
        engineForm()->components(PageHeaderFields::make()->only('title')->toArray()),
        ['title' => 'Projektinfo'],
    );

    expect($fields['payload.hero.title']->getPlaceholder())->toBe('Projektinfo')
        ->and(isMarkedForTheKey($fields['payload.hero.title']))->toBeTrue();
});

it('shows nothing in the title of the page header while the page has no title', function () {
    $fields = fieldsOfEngineForm(engineForm()->components(PageHeaderFields::make()->only('title')->toArray()));

    expect($fields['payload.hero.title']->getPlaceholder())->toBeNull()
        ->and(isMarkedForTheKey($fields['payload.hero.title']))->toBeFalse();
});

it('marks the title of the page header in the form of a page', function () {
    Cms::enableContentPageHeader();
    [, $project] = signInToProject();
    $page = Page::query()->create(['tenant_id' => $project->id, 'content_type' => 'default.page', 'title' => 'Projektinfo', 'path' => '/projektinfo']);

    $html = Livewire::test(EditContent::class, ['record' => $page->getRouteKey()])->assertOk()->html();
    $title = HTMLDocument::createFromString($html, LIBXML_NOERROR)->querySelector('input[id$="payload.hero.title"]');

    expect($title?->getAttribute('placeholder'))->toBe('Projektinfo')
        ->and($title->hasAttribute(FallbackPlaceholder::ATTRIBUTE))->toBeTrue();
});

it('shows the SEO defaults of a tenant that knows them and marks them for the key', function () {
    app(CurrentTenant::class)->set(projectWithSeoDefaults());

    $fields = fieldsOfEngineForm(
        engineForm()->components(SeoFields::make()->only('seo_title', 'seo_description')->toArray()),
        ['title' => 'Projektinfo', 'path' => '/projektinfo'],
    );

    expect($fields['meta.seo_title']->getPlaceholder())->toBe('Projektinfo (/projektinfo) – Baustelle Ulm')
        ->and(isMarkedForTheKey($fields['meta.seo_title']))->toBeTrue()
        ->and($fields['meta.seo_description']->getPlaceholder())->toBe('Alles zur Baustelle in Ulm.')
        ->and(isMarkedForTheKey($fields['meta.seo_description']))->toBeTrue();
});

it('leaves the SEO fields without a placeholder for a tenant that knows no defaults', function () {
    app(CurrentTenant::class)->set(new Project);

    $fields = fieldsOfEngineForm(
        engineForm()->components(SeoFields::make()->only('seo_title', 'seo_description')->toArray()),
        ['title' => 'Projektinfo', 'path' => '/projektinfo'],
    );

    expect($fields['meta.seo_title']->getPlaceholder())->toBeNull()
        ->and(isMarkedForTheKey($fields['meta.seo_title']))->toBeFalse()
        ->and($fields['meta.seo_description']->getPlaceholder())->toBeNull()
        ->and(isMarkedForTheKey($fields['meta.seo_description']))->toBeFalse();
});

it('shows the label a template falls back to in the empty label of a link and marks it for the key', function () {
    $fields = fieldsOfEngineForm(engineForm()->components(
        LinkFields::make('payload.link')->fallbackLabel('Zum Beitrag')->toArray(),
    ));

    expect($fields['payload.link_label']->getPlaceholder())->toBe('Zum Beitrag')
        ->and(isMarkedForTheKey($fields['payload.link_label']))->toBeTrue();
});

it('shows an example in the label of a link while the site names no fallback', function () {
    // Only the template knows what it prints for an empty label: nothing to take over.
    $fields = fieldsOfEngineForm(engineForm()->components(LinkFields::make('payload.link')->toArray()));

    expect($fields['payload.link_label']->getPlaceholder())->toBe('z. B. Mehr erfahren')
        ->and(isMarkedForTheKey($fields['payload.link_label']))->toBeFalse();
});

it('names the option that applies in an empty select and fills none in', function (Closure $form, array $state, string $field, string $applies) {
    $select = fieldsOfEngineForm($form(), $state)[$field];

    expect($select->getPlaceholder())->toBe($applies)
        ->and($select->getDefaultState())->toBeNull()
        // The option can be given up again, and the placeholder reads as one.
        ->and($select->canSelectPlaceholder())->toBeTrue()
        ->and($select->isNative())->toBeFalse()
        // Shown to the editor, and handed to the select as its placeholder, not only as an option.
        ->and($select->isVisible())->toBeTrue()
        ->and($select->toHtml())->toContain('placeholder: '.Js::from($applies)->toHtml());
})->with([
    'the size of a page header' => [
        fn (): Schema => engineForm()->components(PageHeaderFields::make()->only('size')->toArray()),
        [], 'payload.hero.size', 'Kompakt',
    ],
    'the style of a button' => [
        fn (): Schema => ButtonGroupBlock::configureEditorAction(Action::make('block'))->getSchema(engineForm()),
        ['buttons' => ['a' => []]], 'buttons.a.variant', 'Primary (Gradient)',
    ],
    'the size of a button' => [
        fn (): Schema => ButtonGroupBlock::configureEditorAction(Action::make('block'))->getSchema(engineForm()),
        ['buttons' => ['a' => []]], 'buttons.a.size', 'Mittel',
    ],
    'the place of a button\'s icon' => [
        fn (): Schema => ButtonGroupBlock::configureEditorAction(Action::make('block'))->getSchema(engineForm()),
        ['buttons' => ['a' => ['icon' => 'arrow-right']]], 'buttons.a.icon_position', 'Nach dem Text',
    ],
    'the alignment of a button group' => [
        fn (): Schema => ButtonGroupBlock::configureEditorAction(Action::make('block'))->getSchema(engineForm()),
        [], 'alignment', 'Links',
    ],
    'the quality of a video' => [
        fn (): Schema => engineForm()->components([app(MediaBlock::class)->make(null)]),
        // A video outside of the media library: only that one is converted with the block's own quality.
        ['is_video' => true, 'media_path' => 'videos/baustelle.mp4'], 'video_quality', 'Mittel (empfohlen)',
    ],
]);

it('draws a button group that was saved empty with the options its form names', function (array $button, array $group) {
    // The workbench ships no icon sets: one icon of the app's own.
    $icons = sys_get_temp_dir().'/cms-core-fallback-icons-'.getmypid();
    @mkdir($icons, 0777, true);
    file_put_contents($icons.'/door.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M6 3h12v18H6z"/></svg>');
    app(IconFactory::class)->add('icon', ['path' => $icons, 'prefix' => 'icon']);
    Cms::registerButtonIcons(['door' => 'Tür']);

    $document = HTMLDocument::createFromString('<!DOCTYPE html><body>'.ButtonGroupBlock::toHtml([
        'buttons' => [['label' => 'Zum Projekt', 'href' => '/projekt', 'icon' => 'door'] + $button],
    ] + $group, []), LIBXML_NOERROR);

    $link = $document->querySelector('a');

    // Primary, medium (the size without a class of its own), on the left, the icon after the text.
    expect($document->querySelector('div')->getAttribute('class'))->toBe('btn-group btn-group-start')
        ->and($link->getAttribute('class'))->toBe('btn btn-primary')
        ->and($link->firstChild->textContent)->toBe('Zum Projekt')
        ->and($link->lastElementChild?->localName)->toBe('svg');
})->with([
    'without the keys' => [[], []],
    'with empty values, as an emptied select leaves them' => [
        ['variant' => null, 'size' => null, 'icon_position' => null],
        ['alignment' => null],
    ],
]);
