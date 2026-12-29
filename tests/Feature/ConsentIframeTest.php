<?php

/*
 * A video embedded through the consent package's toolbar button, on its whole way:
 * the editor's JSON → the HTML the panel stores → the page → the editor again. The
 * website loads the iframe only once the visitor agrees, so the page needs the
 * wrapper, the category and the address in `data-src` — and never a `src`.
 */

use Dom\HTMLDocument;
use Filament\Facades\Filament;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\StateCasts\RichEditorStateCast;
use Filament\Schemas\Schema;
use Livewire\Livewire;
use Mmoollllee\Cms\Filament\Resources\Contents\Pages\ListContents;
use Mmoollllee\Cms\Support\Content\RichText;

const CONSENT_VIDEO = 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ';

/** @param  array<string, mixed>  $attrs */
function consentVideo(array $attrs = []): array
{
    return ['type' => 'doc', 'content' => [
        ['type' => 'consentIframe', 'attrs' => ['src' => CONSENT_VIDEO, 'data-consent' => 'marketing', 'width' => 800, 'height' => 450, ...$attrs]],
    ]];
}

/** The state cast of the panel's RichEditor: set() opens a stored value, get() saves the editor's JSON. */
function panelEditor(): RichEditorStateCast
{
    signInToProject();
    $livewire = Livewire::test(ListContents::class)->instance();
    Filament::setCurrentPanel(Filament::getPanel('projects'));

    return new RichEditorStateCast(RichEditor::make('body')->container(Schema::make($livewire)));
}

function domOf(string $html): HTMLDocument
{
    return HTMLDocument::createFromString('<!DOCTYPE html><body>'.$html, LIBXML_NOERROR);
}

function expectBlockedVideo(string $html): void
{
    $document = domOf($html);
    $wrapper = $document->querySelector('body > .consent-message--wrapper');
    $iframe = $wrapper?->querySelector('.consent-message--wrapper > iframe');

    expect($document->querySelectorAll('div'))->toHaveCount(1)
        ->and($document->querySelectorAll('iframe'))->toHaveCount(1)
        ->and($wrapper?->getAttribute('data-consent'))->toBe('marketing')
        ->and($wrapper?->getAttribute('data-src-name'))->toBe('www.youtube-nocookie.com')
        ->and($iframe?->getAttribute('data-src'))->toBe(CONSENT_VIDEO)
        ->and($iframe?->getAttribute('data-consent'))->toBe('marketing')
        ->and($iframe?->getAttribute('width'))->toBe('800')
        ->and($iframe?->getAttribute('height'))->toBe('450')
        ->and($iframe?->hasAttribute('src'))->toBeFalse();
}

it('keeps a consent video from the editor to the page and through every further save', function () {
    $editor = panelEditor();

    $stored = $editor->get(consentVideo());
    expectBlockedVideo($stored);
    expectBlockedVideo(RichText::render($stored));

    $reopened = $editor->set($stored);
    expect($reopened['content'])->toHaveCount(1)
        ->and($reopened['content'][0]['type'])->toBe('consentIframe');

    $savedAgain = $editor->get($reopened);
    expect($savedAgain)->toBe($stored)
        ->and($editor->get($editor->set($savedAgain)))->toBe($stored);
});

it('renders a consent video stored as editor JSON', function () {
    expectBlockedVideo(RichText::render(consentVideo()));
    expect(RichText::isBlank(consentVideo()))->toBeFalse();
});

it('unwraps a consent video that earlier saves nested', function () {
    $editor = panelEditor();
    $stored = $editor->get(consentVideo());
    $nested = str_repeat('<div class="consent-message--wrapper consent-iframe-wrapper">', 2).$stored.'</div></div>';

    expectBlockedVideo(RichText::render($nested));
    expect($editor->get($editor->set($nested)))->toBe($stored);
});

it('renders no consent video from an address that could run a script', function (string $src) {
    $document = domOf(RichText::render(consentVideo(['src' => $src])));

    // The consent script copies data-src into src and writes data-src-name into the overlay as HTML.
    expect($document->querySelector('iframe')?->hasAttribute('data-src') ?? false)->toBeFalse()
        ->and($document->querySelector('div')?->getAttribute('data-src-name') ?? 'extern')->not->toContain('<');
})->with([
    'script URL' => ['javascript:alert(1)'],
    'script URL behind whitespace' => [" java\tscript:alert(1)"],
    'data URL' => ['data:text/html,<script>alert(1)</script>'],
    'markup as host' => ['https://<img src=x onerror=alert(1)>/'],
]);
