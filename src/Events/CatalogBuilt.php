<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Events;

use JustinHoltWeb\Awesemo\Models\Source;

/**
 * Dispatched after a catalogue build has written its artifacts — from the CP, the console, the
 * scheduler or the first picker opened. Listen with `Event::listen(CatalogBuilt::class, …)` to
 * warm a CDN, ping a deploy channel, or rebuild a sprite.
 */
readonly class CatalogBuilt
{
    /**
     * @param  array<string, mixed>  $summary  What the build reported: version, icons, aliases, shims, hasPaths…
     */
    public function __construct(
        public Source $source,
        public array $summary,
    ) {}
}
