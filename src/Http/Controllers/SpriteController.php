<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Http\Controllers;

use Illuminate\Http\Response;
use JustinHoltWeb\Awesemo\Plugin;

/**
 * `/awesemo/sprite.svg` — the subset sprite, for `<use href>`.
 *
 * Public: a sprite is the icons the site's pages already draw. 404 when the setting is off or no
 * sprite has been built.
 */
class SpriteController
{
    public function __invoke(): Response
    {
        $plugin = Plugin::getInstance();

        if (! $plugin->getSettings()->spriteRoute) {
            abort(404);
        }

        $svg = $plugin->svg->readSprite();

        if ($svg === null) {
            abort(404, 'No sprite has been built.');
        }

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            // Immutable in practice: the URL carries the sprite's mtime, so a changed sprite is a
            // changed URL and a stale copy can never be served for the current one.
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
