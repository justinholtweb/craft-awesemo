<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Database;

/**
 * Awesemo's table names, unchanged from Awesemo 5. The connection adds the site's table prefix.
 */
final class Tables
{
    /** Icons uploaded to this site. */
    public const string CUSTOM_ICONS = 'awesemo_customicons';

    /** A durable copy of what Awesemo writes to `storage/awesemo/` (catalogue, paths, sprite, usage). */
    public const string ARTIFACTS = 'awesemo_artifacts';
}
