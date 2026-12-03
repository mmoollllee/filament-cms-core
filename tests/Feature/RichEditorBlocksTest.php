<?php

/*
 * The RichEditor's button group and navigation cards print what an editor typed
 * into their labels — as typed, so a visitor reads "Fragen & Antworten", not
 * "Fragen &amp; Antworten".
 */

use Dom\HTMLDocument;
use Mmoollllee\Cms\Filament\RichEditor\Blocks\ButtonGroupBlock;
use Mmoollllee\Cms\Filament\RichEditor\Blocks\NavigationCardGroupBlock;

function renderedBlock(string $html): HTMLDocument
{
    return HTMLDocument::createFromString('<!DOCTYPE html><body>'.$html, LIBXML_NOERROR);
}

it('shows a button label as typed', function () {
    $document = renderedBlock(ButtonGroupBlock::toHtml([
        'buttons' => [['label' => 'Fragen & Antworten', 'href' => '/faq', 'rel' => 'noopener noreferrer']],
    ], []));

    expect($document->querySelector('a.btn')->textContent)->toBe('Fragen & Antworten')
        ->and($document->querySelector('a.btn')->getAttribute('rel'))->toBe('noopener noreferrer');
});

it('shows a navigation card\'s label and text as typed', function () {
    $document = renderedBlock(NavigationCardGroupBlock::toHtml([
        'cards' => [['label' => 'Bau & Planung', 'href' => '/bau', 'text' => 'Von der „Idee“ bis zur <Abnahme>']],
    ], []));

    expect(trim($document->querySelector('.nav-card__label')->textContent))->toBe('Bau & Planung')
        ->and($document->querySelector('.nav-card__text')->textContent)->toBe('Von der „Idee“ bis zur <Abnahme>');
});
