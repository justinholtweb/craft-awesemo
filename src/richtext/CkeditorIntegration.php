<?php

namespace justinholtweb\awesemo\richtext;

use Craft;
use craft\ckeditor\helpers\CkeditorConfig;
use craft\ckeditor\Plugin as CkeditorPlugin;
use justinholtweb\awesemo\Plugin;
use justinholtweb\awesemo\web\assets\ckeditor\AwesemoCkeditorAsset;

/**
 * Teaches CKEditor how to insert an icon.
 *
 * Editing only. What it writes is `<i class="fa-solid fa-user" data-awesemo="solid:user"></i>` —
 * exactly what a developer would type — so an icon written here needs nothing at render time and
 * survives this integration being absent, broken or switched off.
 */
class CkeditorIntegration
{
    public function register(): void
    {
        // `CkeditorConfig` arrived with the ESM/import-map rewrite of the CKEditor plugin. On the
        // older DLL-based versions the package format differs enough that half-registering would
        // break the editor rather than merely lack a button — so on those, do nothing.
        if (!class_exists(CkeditorPlugin::class) || !class_exists(CkeditorConfig::class)) {
            return;
        }

        CkeditorPlugin::registerCkeditorPackage(AwesemoCkeditorAsset::class, 'index.js');

        CkeditorConfig::registerPackage(AwesemoCkeditorAsset::NAMESPACE, [
            'plugins' => [AwesemoCkeditorAsset::PLUGIN_NAME],
            'toolbarItems' => [AwesemoCkeditorAsset::TOOLBAR_ITEM],
        ]);

        // …and add the import-map entry ourselves.
        //
        // The CKEditor plugin adds one for every registered package, but it does so in its own
        // `init()` — and plugins initialise in handle order, so `ckeditor` has already been and
        // gone by the time `awesemo` registers anything. Without this the editor loads a script
        // that imports a bare specifier nothing has mapped, and the *whole field* fails to boot,
        // not just our button.
        $view = Craft::$app->getView();
        $assetManager = $view->getAssetManager();
        $bundle = $assetManager->getBundle(AwesemoCkeditorAsset::class);

        if ($bundle instanceof AwesemoCkeditorAsset) {
            // With a timestamp, deliberately. A published directory's hash comes from its path
            // and its *directory* mtime, and editing a file inside it does not change that — so
            // without `?v=`, the module URL stays identical while its contents change, and every
            // browser that has already imported it keeps running the old copy.
            $view->registerJsImport(AwesemoCkeditorAsset::NAMESPACE, $assetManager->getAssetUrl($bundle, 'index.js', true));
        }

        // The editor is about to draw Font Awesome classes inside a CP iframe-less field, and the
        // CP does not load Font Awesome on its own.
        Plugin::getInstance()->delivery->registerCp($view);
    }
}
