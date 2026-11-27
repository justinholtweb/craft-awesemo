<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Http\Controllers\Concerns;

use JustinHoltWeb\Awesemo\Plugin;
use Throwable;

use function CraftCms\Cms\currentUser;

/**
 * What every Awesemo screen needs: the site's own Font Awesome, so the icons on the screen are
 * drawn by the version the site is on, and whether the viewer may change anything.
 */
trait RendersScreens
{
    /**
     * The stylesheets the screen's partial links itself, as well as registering them for a full
     * page load: a client-side visit swaps the content without re-rendering `<head>`.
     *
     * @return list<string>
     */
    protected function screenCss(): array
    {
        try {
            $plugin = Plugin::getInstance();
            $plugin->delivery->registerCp();

            return array_values($plugin->sources->getSource()->getCpCssUrls());
        } catch (Throwable) {
            return [];
        }
    }

    protected function canManage(): bool
    {
        return (bool) currentUser()?->can(Plugin::PERMISSION_MANAGE);
    }
}
