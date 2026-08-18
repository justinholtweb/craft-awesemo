<?php

namespace justinholtweb\awesemo\web\assets\runtime;

use craft\web\AssetBundle;

/**
 * The handful of rules an inline-SVG icon needs when no Font Awesome stylesheet is on the page.
 *
 * Registered only in that case — see {@see \justinholtweb\awesemo\services\Delivery}. When the
 * real stylesheet is loaded it already defines all of this, and better.
 */
class RuntimeAsset extends AssetBundle
{
    public $sourcePath = __DIR__ . '/dist';

    public $css = ['awesemo.css'];
}
