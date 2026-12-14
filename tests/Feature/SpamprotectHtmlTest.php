<?php

/*
 * mailto:/tel: links in rich text are rebuilt as encrypted spamprotect links.
 * mmoollllee/filami, which names their click events, is only suggested: a host
 * without it — like this workbench — still gets protected links, just unmeasured.
 */

use Mmoollllee\Cms\Support\SpamprotectHtml;

it('protects mail and phone links in a host without filami', function () {
    $html = SpamprotectHtml::protectEmails('<p><a href="mailto:info@example.com">Schreiben Sie uns</a> oder <a href="tel:+497311234">rufen Sie an</a>.</p>');

    expect($html)->toContain('data-spamprotect-token')
        ->toContain('Schreiben Sie uns')
        ->toContain('rufen Sie an')
        ->not->toContain('mailto:')
        ->not->toContain('tel:')
        ->not->toContain('data-filami-event');
});

it('hands back the html without the encoding hint it parses with', function () {
    $html = SpamprotectHtml::protectEmails('<p>Grüße, <a href="tel:+497311234">rufen Sie an</a>.</p>');

    // Older libxml writes ü as a named entity — the same page in the browser.
    expect($html)->not->toContain('?xml')
        ->and(html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'))->toStartWith('<p>Grüße, ');
});

it('keeps an address that is its own link text encoded in the markup', function (string $link, string $address) {
    $html = SpamprotectHtml::protectEmails("<p>{$link}</p>");

    expect($html)->not->toContain($address)
        ->toContain(mb_encode_numericentity($address, [0x0, 0x10FFFF, 0, 0xFFFFFF], 'UTF-8'));
})->with([
    'a mail address' => ['<a href="mailto:info@example.com">info@example.com</a>', 'info@example.com'],
    'a phone number' => ['<a href="tel:+497311234">+497311234</a>', '+497311234'],
    'a phone number written with spaces' => ['<a href="tel:07311234">0731 1234</a>', '0731 1234'],
    'a number the link picker wrote with %20' => ['<a href="tel:+49%20731%201234">+49 731 1234</a>', '+49 731 1234'],
    'a national number on an international link' => ['<a href="tel:+497311234">0731 1234</a>', '0731 1234'],
    'a number written with (0)' => ['<a href="tel:+497311234">+49 (0)731 1234</a>', '+49 (0)731 1234'],
    'a mail address with a subject' => ['<a href="mailto:info@example.com?subject=Termin">info@example.com</a>', 'info@example.com'],
    'an upper-case scheme' => ['<a href="Tel:+497311234">+497311234</a>', '+497311234'],
]);

it('keeps the icon of a button that shows its address', function (string $href, string $title, string $address) {
    $html = SpamprotectHtml::protectEmails("<a class=\"btn\" href=\"{$href}\"><svg viewBox=\"0 0 24 24\"><title>{$title}</title></svg> {$address}</a>");

    expect($html)->toContain('class="btn"')
        ->toContain("<title>{$title}</title></svg>")
        ->not->toContain($address);
})->with([
    'a phone button' => ['tel:+497311234', 'Telefon', '+497311234'],
    'a mail button' => ['mailto:info@example.com', 'E-Mail', 'info@example.com'],
]);

it('encodes an attribute that names the address', function () {
    $html = SpamprotectHtml::protectEmails('<a href="mailto:info@example.com" title="E-Mail an info@example.com" aria-label="Schreiben Sie uns">Schreiben Sie uns</a>');

    expect($html)->not->toContain('info@example.com')
        ->toContain('title="'.mb_encode_numericentity('E-Mail an info@example.com', [0x0, 0x10FFFF, 0, 0xFFFFFF], 'UTF-8').'"')
        ->toContain('aria-label="Schreiben Sie uns"');
});

it('drops wire:navigate from a protected link', function () {
    $html = SpamprotectHtml::protectEmails('<a class="btn" href="tel:+497311234" wire:navigate="true">Anrufen</a>');

    expect($html)->not->toContain('wire:navigate')
        ->toContain('class="btn"');
});

it('keeps the words around a link that has no paragraph of its own', function () {
    $html = SpamprotectHtml::protectEmails('Rufen Sie an: <a href="tel:07311234">Praxis</a> oder schreiben Sie.');

    expect($html)->toStartWith('Rufen Sie an: <a ')
        ->toEndWith('</a> oder schreiben Sie.');
});

it('keeps the address of a link protected before encoded', function () {
    $encoded = mb_encode_numericentity('info@example.com', [0x0, 0x10FFFF, 0, 0xFFFFFF], 'UTF-8');

    $html = SpamprotectHtml::protectEmails('<p><a href="#" data-spamprotect-token="token">'.$encoded.'</a> oder <a href="tel:+497311234">rufen Sie an</a>.</p>');

    expect($html)->not->toContain('info@example.com')
        ->toContain($encoded);
});
