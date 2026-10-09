<?php

namespace Mmoollllee\Cms\Contracts;

/**
 * A tenant that knows the defaults its pages fall back to in the head. The SEO
 * fields show them as placeholders; without them the fields stay empty.
 */
interface HasSeoDefaults
{
    /** The page title a record would get with this title and path. */
    public function frontendTitleForValues(?string $title, ?string $path): string;

    public function resolvedDefaultSeoDescription(): ?string;
}
