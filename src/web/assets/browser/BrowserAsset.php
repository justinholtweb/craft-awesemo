<?php

namespace justinholtweb\awesemo\web\assets\browser;

use craft\web\AssetBundle;
use justinholtweb\awesemo\web\assets\picker\PickerAsset;

/**
 * The Icons screen: search the catalogue, and copy the snippet for whatever you find.
 */
class BrowserAsset extends AssetBundle
{
    public $sourcePath = __DIR__ . '/dist';

    public $depends = [
        PickerAsset::class,
    ];

    public $js = ['awesemo-browser.js'];

    public $css = ['awesemo-browser.css'];
}
