<?php

namespace justinholtweb\awesemo\web\assets\editor;

use craft\web\AssetBundle;
use justinholtweb\awesemo\web\assets\picker\PickerAsset;

/**
 * The Icon field's input.
 */
class EditorAsset extends AssetBundle
{
    public $sourcePath = __DIR__ . '/dist';

    public $depends = [
        PickerAsset::class,
    ];

    public $js = ['awesemo-editor.js'];

    public $css = ['awesemo-editor.css'];
}
