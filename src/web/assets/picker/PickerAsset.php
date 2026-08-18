<?php

namespace justinholtweb\awesemo\web\assets\picker;

use craft\web\AssetBundle;
use craft\web\assets\cp\CpAsset;

/**
 * The icon picker, shared by every surface that inserts an icon.
 *
 * One picker rather than one per editor: the choice an author is making — which icon — is the
 * same whatever is doing the asking, and a second implementation would drift from the first.
 */
class PickerAsset extends AssetBundle
{
    public $sourcePath = __DIR__ . '/dist';

    public $depends = [
        CpAsset::class,
    ];

    public $js = ['awesemo-picker.js'];

    public $css = ['awesemo-picker.css'];
}
