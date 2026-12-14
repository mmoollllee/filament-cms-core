<?php

/*
 * The RichEditor's button group and navigation cards print what an editor typed
 * into their labels — as typed, so a visitor reads "Fragen & Antworten", not
 * "Fragen &amp; Antworten". A button's icon comes from the app's `icon` set,
 * and only an icon the group offers is drawn. A phone or mail button stays a
 * button, icon included, once its address is hidden from scrapers.
 */

use BladeUI\Icons\Exceptions\SvgNotFound;
use BladeUI\Icons\Factory as IconFactory;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\Exceptions;
use Mmoollllee\Cms\Cms;
use Mmoollllee\Cms\Filament\RichEditor\Blocks\ButtonGroupBlock;
use Mmoollllee\Cms\Filament\RichEditor\Blocks\NavigationCardGroupBlock;
use Mmoollllee\Cms\Filament\RichEditor\IconOptions;
use Mmoollllee\Cms\Support\Content\RichText;

function renderedBlock(string $html): HTMLDocument
{
    return HTMLDocument::createFromString('<!DOCTYPE html><body>'.$html, LIBXML_NOERROR);
}

/**
 * An app icon set (prefix `icon`) holding a phone icon — the workbench ships no
 * icon sets. With the file there, a phone that is not drawn was refused.
 */
function registerPhoneIconSet(): void
{
    $icons = sys_get_temp_dir().'/cms-core-button-icons-'.getmypid();
    @mkdir($icons, 0777, true);
    file_put_contents($icons.'/phone.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/></svg>');
    app(IconFactory::class)->add('icon', ['path' => $icons, 'prefix' => 'icon']);
}

/** A button group holding one "Termin vereinbaren" button with a phone icon. */
function appointmentButtonGroup(): HTMLDocument
{
    return renderedBlock(ButtonGroupBlock::toHtml([
        'buttons' => [['label' => 'Termin vereinbaren', 'href' => 'tel:+49731123456', 'icon' => 'phone', 'icon_position' => 'before']],
    ], []));
}

it('offers and draws an icon the app registered', function () {
    registerPhoneIconSet();

    Cms::registerButtonIcons(['phone' => 'Telefon']);

    expect(IconOptions::options())->toMatchArray(['arrow-right' => '→ Arrow Right', 'phone' => 'Telefon'])
        ->and(array_key_last(IconOptions::options()))->toBe('phone')
        ->and(appointmentButtonGroup()->querySelector('a.btn svg path')?->getAttribute('d'))->toStartWith('M5 4h4l2 5');
});

it('draws no icon the app did not register', function () {
    registerPhoneIconSet();

    $button = appointmentButtonGroup()->querySelector('a.btn');

    expect(IconOptions::options())->not->toHaveKey('phone')
        ->and($button->querySelector('svg'))->toBeNull()
        ->and($button->textContent)->toBe('Termin vereinbaren');
});

it('draws a registered icon without its file as no icon', function () {
    Exceptions::fake();
    registerPhoneIconSet();

    Cms::registerButtonIcons(['mail' => 'E-Mail']);

    $button = renderedBlock(ButtonGroupBlock::toHtml([
        'buttons' => [['label' => 'Schreiben Sie uns', 'href' => '/kontakt', 'icon' => 'mail', 'icon_position' => 'before']],
    ], []))->querySelector('a.btn');

    expect($button->querySelector('svg'))->toBeNull()
        ->and(trim($button->textContent))->toBe('Schreiben Sie uns');

    Exceptions::assertReported(SvgNotFound::class);
});

it('refuses icons registered without names', function () {
    expect(fn () => Cms::registerButtonIcons(['phone', 'mail']))->toThrow(InvalidArgumentException::class);
});

it('keeps a contact button a button when its address is hidden', function (string $scheme, string $address) {
    registerPhoneIconSet();
    Cms::registerButtonIcons(['phone' => 'Telefon']);

    $html = RichText::render(['type' => 'doc', 'content' => [['type' => 'customBlock', 'attrs' => ['id' => 'buttonGroup', 'config' => [
        'buttons' => [['label' => 'Termin vereinbaren', 'href' => $scheme.$address, 'variant' => 'primary', 'rel' => 'nofollow', 'icon' => 'phone', 'icon_position' => 'before']],
    ]]]]]);
    $button = renderedBlock($html)->querySelector('a[data-spamprotect-token]');

    expect($button?->getAttribute('class'))->toBe('btn btn-primary')
        ->and($button->getAttribute('rel'))->toBe('nofollow')
        ->and($button->getAttribute('href'))->toBe('#')
        ->and($button->querySelector('svg path')?->getAttribute('d'))->toStartWith('M5 4h4l2 5')
        ->and(trim($button->textContent))->toBe('Termin vereinbaren')
        ->and($html)->not->toContain($scheme)
        ->not->toContain($address);
})->with([
    'a phone button' => ['tel:', '+497333954808'],
    'a mail button' => ['mailto:', 'praxis@example.com'],
]);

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
