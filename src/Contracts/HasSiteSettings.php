<?php

namespace Mmoollllee\Cms\Contracts;

/**
 * A tenant whose contact and company settings rich text may quote: the default
 * shortcodes and merge tags ([company_name], [contact_address], …) resolve
 * against it. Without it they render empty.
 */
interface HasSiteSettings
{
    public function resolvedSiteSetting(string $field, mixed $default = null): mixed;
}
