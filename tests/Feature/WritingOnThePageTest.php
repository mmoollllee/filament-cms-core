<?php

/*
 * The editor tried out for v1.0 (Cms::useEditor()): Filament's own builder, each block's
 * form in a window of its own, and room for a split view that shows the website beside the
 * form and has its texts written there. Two answers of the engine keep such a view from
 * damaging content. Which texts the website shows as the editor holds them: only those can
 * be read back from it. And which place in the form a block of the website has: a click
 * there must open that block and no other.
 */

use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;
use Mmoollllee\Cms\Cms;
use Mmoollllee\Cms\Filament\Resources\Contents\Pages\EditContent;
use Mmoollllee\Cms\Support\Content\Blocks\fragment\FragmentBlock;
use Mmoollllee\Cms\Support\Content\RichText;
use Mmoollllee\Cms\Support\Preview\BlockMarks;
use Workbench\App\Models\Page;

afterEach(fn () => BlockMarks::stop());

/**
 * A page of two sections around one that is switched off.
 */
function pageOfThreeSections(int $projectId, string $path = '/projektinfo'): Page
{
    return Page::query()->create([
        'tenant_id' => $projectId,
        'content_type' => 'default.page',
        'title' => 'Projektinfo',
        'path' => $path,
        'blocks' => [
            ['type' => 'section', 'data' => ['blocks' => [
                ['type' => 'text', 'data' => ['content' => '<p>Planung</p>']],
                ['type' => 'text', 'data' => ['content' => '<p>Montage</p>']],
            ]]],
            ['type' => 'section', 'data' => ['active' => false, 'blocks' => [['type' => 'text', 'data' => ['content' => '<p>Entwurf</p>']]]]],
            ['type' => 'section', 'data' => ['blocks' => [['type' => 'text', 'data' => ['content' => '<p>Wartung</p>']]]]],
        ],
    ]);
}

/**
 * The places the blocks of rendered HTML name, in the order of the page.
 *
 * @return list<string>
 */
function blockPlacesIn(string $html): array
{
    preg_match_all('/'.BlockMarks::ATTRIBUTE.'="([^"]*)"/', $html, $places);

    return $places[1];
}

it('takes a text for shown as written only while rendering leaves it alone', function (string|array|null $content, bool $isShownAsWritten) {
    expect(RichText::rendersAsWritten($content))->toBe($isShownAsWritten);
})->with([
    'no text' => [null, true],
    'paragraphs with formatting and a plain link' => ['<p>Seit <strong>1997</strong> in <em>Laichingen</em>, mehr <a href="https://example.com/ueber-uns" target="_blank" rel="noopener">über uns</a>.</p>', true],
    'a heading and a list' => ['<h2>Leistungen</h2><ul><li><p>Planung</p></li><li><p>Montage</p></li></ul>', true],
    'the alignment every paragraph has' => ['<p style="text-align: start">Planung</p>', true],
    'a document of paragraphs' => [['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Seit 1997.']]]]], true],
    'a centered paragraph' => ['<p style="text-align: center">Planung</p>', false],
    'a button group' => [['type' => 'doc', 'content' => [['type' => 'customBlock', 'attrs' => ['id' => 'buttonGroup', 'config' => ['buttons' => [['label' => 'Kontakt', 'url' => '/kontakt']]]]]]], false],
    'a shortcode' => ['<p>Stand [year]</p>', false],
    'a merge tag' => ['<p>Stand {{ year }}</p>', false],
    'a mail address' => ['<p><a href="mailto:info@example.com">Schreiben Sie uns</a></p>', false],
    'a phone number' => ['<p><a href="tel:+497333123">Rufen Sie an</a></p>', false],
    'a link with a tooltip' => ['<p><a href="/kontakt" title="Zum Kontakt">Kontakt</a></p>', false],
    'a link styled as a button' => ['<p><a class="btn" href="/kontakt">Kontakt</a></p>', false],
    'a picture' => ['<p>Planung</p><img src="/storage/plan.jpg" alt="Plan">', false],
    'a table' => ['<table><tbody><tr><td><p>Planung</p></td></tr></tbody></table>', false],
    'markup the editor has no button for' => ['<div><p>Planung</p></div>', false],
    'an attribute behind a slash' => ['<p/class="lead">Planung</p>', false],
]);

it('lets a split view write a page\'s plain texts on the website, but no address and no text rendering changes', function () {
    [, $project] = signInToProject();
    $page = Page::query()->create([
        'tenant_id' => $project->id,
        'content_type' => 'default.page',
        'title' => 'Projektinfo',
        'path' => '/projektinfo',
        'template' => 'landing',
        'blocks' => [['type' => 'section', 'data' => ['blocks' => [
            ['type' => 'text', 'data' => ['eyebrow' => 'Seit 1997', 'content' => '<p>Planung und Montage.</p>']],
            ['type' => 'text', 'data' => ['content' => '<p><a href="mailto:info@example.com">Schreiben Sie uns</a></p>']],
        ]]]],
    ]);

    $editor = Livewire::test(EditContent::class, ['record' => $page->getRouteKey()]);
    $section = array_key_first($editor->get('data.blocks'));
    [$plain, $withAddress] = array_keys($editor->get("data.blocks.{$section}.data.blocks"));
    $isWrittenOnThePage = fn (string $field): bool => $editor->instance()->isInlineEditable(
        $editor->instance()->getSchemaComponent("form.{$field}", withHidden: true),
    );

    expect($isWrittenOnThePage('title'))->toBeTrue()
        ->and($isWrittenOnThePage("blocks.{$section}.data.blocks.{$plain}.data.eyebrow"))->toBeTrue()
        ->and($isWrittenOnThePage("blocks.{$section}.data.blocks.{$plain}.data.content"))->toBeTrue()
        ->and($isWrittenOnThePage("blocks.{$section}.data.blocks.{$withAddress}.data.content"))->toBeFalse()
        ->and($isWrittenOnThePage('path'))->toBeFalse()
        ->and($isWrittenOnThePage('template'))->toBeFalse()
        ->and($isWrittenOnThePage('meta.seo_title'))->toBeFalse();
});

it('tells each block of the website its place in the form, counting the ones switched off', function () {
    [, $project] = signInToProject();
    $page = pageOfThreeSections($project->id);

    BlockMarks::start($page);
    $html = Blade::render('<x-site.content-blocks :content="$content" />', ['content' => $page]);

    expect(blockPlacesIn($html))->toBe([
        'blocks.0',
        'blocks.0.data.blocks.0',
        'blocks.0.data.blocks.1',
        'blocks.2',
        'blocks.2.data.blocks.0',
    ]);
});

it('names no place unless a preview marks the record', function () {
    [, $project] = signInToProject();
    $page = pageOfThreeSections($project->id);

    $html = Blade::render('<x-site.content-blocks :content="$content" />', ['content' => $page]);

    expect(blockPlacesIn($html))->toBe([]);
});

it('names no place for a part of the page\'s blocks, whose positions are not the form\'s', function () {
    [, $project] = signInToProject();
    $page = pageOfThreeSections($project->id);

    BlockMarks::start($page);
    $html = Blade::render('<x-site.content-blocks :blocks="$blocks" :content="$content" />', [
        'blocks' => array_slice($page->blocks, 2),
        'content' => $page,
    ]);

    expect(blockPlacesIn($html))->toBe([]);
});

it('names no place for the blocks of a fragment the page embeds', function () {
    [, $project] = signInToProject();
    $page = pageOfThreeSections($project->id);
    $fragment = pageOfThreeSections($project->id, '/baustein');

    BlockMarks::start($page);
    $html = FragmentBlock::renderBlocks($fragment, $page, $project);

    expect($html)->toContain('Planung')
        ->and(blockPlacesIn($html))->toBe([]);
});

it('edits a block in a window that holds its title, in the editor tried out for v1.0', function () {
    Cms::useEditor(Cms::EDITOR_FILAMENT);
    [, $project] = signInToProject();
    $page = pageOfThreeSections($project->id);

    $editor = Livewire::test(EditContent::class, ['record' => $page->getRouteKey()]);
    $section = array_key_first($editor->get('data.blocks'));

    $editor->mountAction(TestAction::make('edit')->schemaComponent('blocks')->arguments(['item' => $section]))
        ->fillForm(['title' => 'Leistungen'])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect($editor->get("data.blocks.{$section}.data.title"))->toBe('Leistungen')
        ->and($editor->get("data.blocks.{$section}.data.blocks"))->toHaveCount(2);
});

it('keeps the editor of today unless the new one is named', function () {
    Cms::useEditor('split');

    expect(Cms::editor())->toBe(Cms::EDITOR_CLASSIC);
});
