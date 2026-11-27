<?php

declare(strict_types=1);

use JustinHoltWeb\Awesemo\Plugin;
use JustinHoltWeb\Awesemo\Tests\TestCase;

require_once __DIR__.'/Support/Fixtures.php';

/*
 | Every suite runs on a real Craft 6 install with Awesemo installed, on in-memory SQLite
 | (CraftCms\Cms\Plugin\Testing\PluginTestCase), so nothing touches a shared database.
 */
uses(TestCase::class)->in('Unit', 'Feature');

/** The plugin, with a catalogue built from the real CDN (once per run: `storage/` outlives a test). */
function awesemo(): Plugin
{
    $plugin = Plugin::getInstance();

    if (! $plugin->catalog->getIsBuilt()) {
        $plugin->catalog->build(null, true);
    }

    return $plugin;
}
