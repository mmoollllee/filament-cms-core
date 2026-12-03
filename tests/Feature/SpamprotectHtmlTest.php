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
