<?php

/*
 * Rich text reaches a browser through RichText::render(): on the website, and in
 * the block builder's inline preview, where staff see what someone else typed. A
 * stored value can be anything a client sends — an HTML string or TipTap JSON,
 * from the editor or from a hand-made Livewire update. Whatever it holds, the
 * rendered HTML must not run a script for whoever views it, and must keep the
 * markup the engine's own editor writes.
 */

use BladeUI\Icons\Factory as IconFactory;
use Dom\HTMLDocument;
use Illuminate\Support\HtmlString;
use Mmoollllee\Cms\Filament\RichEditor\Renderer;
use Mmoollllee\Cms\Support\Content\RichText;
use Mmoollllee\Cms\Support\Shortcodes;

beforeEach(function () {
    Shortcodes::reset();

    // `[logo]` and the button group's icons render through blade-icons; the
    // workbench ships no icon sets.
    $icons = sys_get_temp_dir().'/cms-core-rich-text-icons-'.getmypid();
    @mkdir($icons, 0777, true);
    file_put_contents($icons.'/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="10" height="10"/></svg>');
    file_put_contents($icons.'/arrow-right.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M5 12h14"/></svg>');
    app(IconFactory::class)->add('image', ['path' => $icons, 'prefix' => 'image']);
    app(IconFactory::class)->add('icon', ['path' => $icons, 'prefix' => 'icon']);
});

afterEach(fn () => Shortcodes::reset());

/**
 * What would run a script, read from the DOM a browser builds from the HTML:
 * script elements, event-handler attributes and script URLs in any attribute.
 *
 * @return list<string>
 */
function scriptVectorsIn(string $html): array
{
    $document = HTMLDocument::createFromString('<!DOCTYPE html><body>'.$html.'</body>', LIBXML_NOERROR);
    $found = [];

    foreach ($document->getElementsByTagName('*') as $element) {
        $tag = strtolower($element->localName);

        if ($tag === 'script') {
            $found[] = 'a <script> element';
        }

        foreach ($element->attributes as $attribute) {
            $name = strtolower($attribute->name);
            // Browsers ignore whitespace and control characters inside a scheme.
            $value = strtolower(preg_replace('/[\x00-\x20]+/', '', $attribute->value));

            if (str_starts_with($name, 'on')) {
                $found[] = "a {$name} handler on <{$tag}>";
            }

            if (str_starts_with($value, 'javascript:') || str_starts_with($value, 'vbscript:') || str_starts_with($value, 'data:text/html')) {
                $found[] = "a script URL in {$name} of <{$tag}>";
            }
        }
    }

    return $found;
}

/** @param  list<array<string, mixed>>  $content */
function tipTapDocument(array $content): array
{
    return ['type' => 'doc', 'content' => $content];
}

/** @param  list<array<string, mixed>>  $marks */
function tipTapText(string $text, array $marks = []): array
{
    return ['type' => 'paragraph', 'content' => [array_filter(['type' => 'text', 'text' => $text, 'marks' => $marks])]];
}

dataset('shortcodes inside a tag', [
    'HTML string' => ['<p><a href="/kontakt" title=\'[logo class="onmouseover=alert(1)//"]\'>Kontakt</a></p>'],
    'TipTap JSON' => [tipTapDocument([
        tipTapText('Kontakt', [['type' => 'link', 'attrs' => ['href' => '/kontakt', 'title' => '[logo class="onmouseover=alert(1)//"]']]]),
    ])],
]);

dataset('script payloads', [
    'script element (HTML)' => ['<p>Text</p><script>alert(1)</script>'],
    'event handlers (HTML)' => ['<div class="box" onclick="alert(1)"><p><img src="/a.jpg" onerror="alert(1)"><span class="pill" onmouseover="alert(1)">x</span><button class="b" onclick="alert(1)">b</button></p></div>'],
    'script link (HTML)' => ['<p><a href="javascript:alert(1)">x</a><a href="java&#x09;script:alert(1)">y</a></p>'],
    'script as text (JSON)' => [tipTapDocument([tipTapText('<script>alert(1)</script>')])],
    'script link (JSON)' => [tipTapDocument([tipTapText('x', [['type' => 'link', 'attrs' => ['href' => 'javascript:alert(1)']]])])],
    'raw block HTML (JSON)' => [tipTapDocument([['type' => 'renderedCustomBlock', 'attrs' => ['id' => 'buttonGroup'], 'html' => '<img src="x" onerror="alert(1)">']])],
    'raw merge-tag HTML (JSON)' => [tipTapDocument([['type' => 'paragraph', 'content' => [['type' => 'rawHtmlMergeTag', 'attrs' => ['id' => 'company_name'], 'html' => '<img src="x" onerror="alert(1)">']]]])],
    'script URL as image source (JSON)' => [tipTapDocument([['type' => 'image', 'attrs' => ['src' => 'javascript:alert(1)', 'alt' => 'Bild']]])],
    'script link in a button block (JSON)' => [tipTapDocument([['type' => 'customBlock', 'attrs' => ['id' => 'buttonGroup', 'config' => [
        'buttons' => [['label' => '<b onmouseover="alert(1)">x</b>', 'href' => 'javascript:alert(1)', 'variant' => '" onmouseover="alert(1)', 'rel' => '" onmouseover="alert(1)']],
    ]]]])],
]);

it('leaves a shortcode inside a tag as it is', function (string|array $content) {
    $html = RichText::render($content);

    expect(scriptVectorsIn($html))->toBe([])
        ->and(HTMLDocument::createFromString('<!DOCTYPE html><body>'.$html, LIBXML_NOERROR)->querySelector('a')->getAttribute('title'))
        ->toBe('[logo class="onmouseover=alert(1)//"]');
})->with('shortcodes inside a tag');

it('leaves a shortcode inside a tag as it is in the builder preview', function (string|array $content) {
    $html = view('blocks::text.preview', ['content' => $content])->render();

    expect(scriptVectorsIn($html))->toBe([]);
})->with('shortcodes inside a tag');

it('renders no script from rich text', function (string|array $content) {
    expect(scriptVectorsIn(RichText::render($content)))->toBe([]);
})->with('script payloads');

it('renders no script from rich text in the builder preview', function (string|array $content) {
    expect(scriptVectorsIn(view('blocks::text.preview', ['content' => $content])->render()))->toBe([]);
})->with('script payloads');

it('keeps the markup the engine\'s editor writes', function (string $content, array $kept) {
    // The sanitizer writes some characters as references (`+` as `&#43;`),
    // which a browser reads back as they were.
    $html = html_entity_decode(RichText::render($content), ENT_QUOTES | ENT_HTML5);

    foreach ($kept as $fragment) {
        expect($html)->toContain($fragment);
    }
})->with([
    'a link of the link picker' => [
        '<p><a href="/kontakt" wire:navigate="true" class="btn btn-primary" title="Kontakt" target="_blank" rel="noopener">Kontakt</a></p>',
        ['href="/kontakt"', 'wire:navigate', 'class="btn btn-primary"', 'title="Kontakt"', 'target="_blank"', 'rel="noopener"'],
    ],
    'links with every scheme the link mark keeps' => [
        '<p><a href="sms:+491701234567">SMS</a> <a href="callto:+497311234">Anruf</a> <a href="#anfahrt">Anfahrt</a></p>',
        ['href="sms:+491701234567"', 'href="callto:+497311234"', 'href="#anfahrt"'],
    ],
    'an editorial button' => [
        '<p><button type="button" class="consent-control--open">Cookie-Einstellungen</button></p>',
        ['<button ', 'class="consent-control--open"', 'type="button"', '>Cookie-Einstellungen</button>'],
    ],
    'divs and spans with classes' => [
        '<div class="callout"><p>Hinweis <span class="pill">neu</span></p></div>',
        ['<div class="callout">', '<span class="pill">neu</span>'],
    ],
    'an image' => [
        '<p><img src="/storage/bild.jpg" alt="Bild" width="300" height="200" loading="lazy"></p>',
        ['src="/storage/bild.jpg"', 'alt="Bild"', 'width="300"', 'height="200"', 'loading="lazy"'],
    ],
    'a shortcode in the text' => [
        '<p>[logo class="h-8"]</p>',
        ['<svg class="h-8"', '<rect width="10" height="10"/>'],
    ],
]);

it('keeps the address of a phone or mail link typed with spaces', function (string $content, string $href) {
    // At the renderer: RichText::render() goes on to hide the address behind an
    // encrypted spamprotect link, where a test can no longer read it.
    $html = Renderer::make($content)->toHtml();

    expect(HTMLDocument::createFromString('<!DOCTYPE html><body>'.$html, LIBXML_NOERROR)->querySelector('a')->getAttribute('href'))
        ->toBe($href);
})->with([
    'a phone number' => ['<p><a href="tel:+49 731 123 45">Anrufen</a></p>', 'tel:+49%20731%20123%2045'],
    'a pasted phone number' => ["<p><a href=\" tel:+49\u{00A0}731\u{00A0}123\u{00A0}45 \">Anrufen</a></p>", 'tel:+49%20731%20123%2045'],
    'a mail with a subject' => ['<p><a href="mailto:info@example.com?subject=Anfrage zur Miete">Schreiben</a></p>', 'mailto:info@example.com?subject=Anfrage%20zur%20Miete'],
]);

it('keeps the markup of a registered block', function () {
    $html = RichText::render(tipTapDocument([['type' => 'customBlock', 'attrs' => ['id' => 'buttonGroup', 'config' => [
        'buttons' => [['label' => 'Kontakt', 'href' => '/kontakt', 'wire_navigate' => true, 'icon' => 'arrow-right']],
    ]]]]));

    expect($html)->toContain('class="btn btn-primary"')
        ->toContain('href="/kontakt"')
        ->toContain('wire:navigate')
        ->toContain('<path d="M5 12h14"/>');
});

it('keeps the markup of a registered merge tag', function () {
    // A package's merge tag: the encrypted contact links write data attributes
    // and the consent control a button, neither of which a sanitizer keeps.
    Shortcodes::extendDefaultsUsing(fn () => Shortcodes::registerMergeTagValue(
        'contact_link',
        fn (): HtmlString => new HtmlString('<a href="#" data-spamprotect-token="t0k3n">Schreiben Sie uns</a>'),
    ));

    $html = RichText::render(tipTapDocument([
        ['type' => 'paragraph', 'content' => [['type' => 'mergeTag', 'attrs' => ['id' => 'contact_link']]]],
    ]));

    expect($html)->toContain('<a href="#" data-spamprotect-token="t0k3n">Schreiben Sie uns</a>');
});
