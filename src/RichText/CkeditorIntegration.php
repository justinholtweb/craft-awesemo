<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\RichText;

use CraftCms\Ckeditor\Data\CkeditorPackage;
use CraftCms\Ckeditor\Events\HtmlSanitizerConfigResolving;
use CraftCms\Ckeditor\Support\CkeditorAssets;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use JustinHoltWeb\Awesemo\Plugin;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Throwable;

/**
 * Teaches CKEditor how to insert an icon.
 *
 * Editing only. What it writes is `<i class="fa-solid fa-user" data-awesemo="solid:user"
 * aria-hidden="true"></i>` — exactly what a developer would type — so an icon written here needs
 * nothing at render time and survives this integration being absent, broken or switched off.
 *
 * Two parts, both no-ops without CKEditor 6 installed:
 *
 * - a CKEditor package: an import-map entry for `resources/modules/ckeditor-awesemo.js`, its
 *   plugin and its `awesemoIcon` toolbar item, which then appears in every CKEditor field's
 *   toolbar settings. Registered from `boot()`: CKEditor writes the import map once all plugins
 *   have booted, so anything registered by then is included.
 * - the HTML sanitizer, which CKEditor 6 runs on save in place of Craft 5's HTML Purifier: it is
 *   told that `data-awesemo` and `aria-hidden` belong on the elements an icon can be. Without it
 *   the editor's own markup would lose the attribute it recognises icons by on every save.
 */
class CkeditorIntegration
{
    public const string PACKAGE = '@justinholtweb/awesemo-ckeditor';

    public const string PLUGIN_NAME = 'AwesemoIcon';

    public const string TOOLBAR_ITEM = 'awesemoIcon';

    /** The elements an icon can be: CKEditor writes `<i>`, older content has `span`/`em`. */
    public const array ICON_ELEMENTS = ['i', 'span', 'em'];

    public static function available(): bool
    {
        return class_exists(CkeditorAssets::class) && class_exists(CkeditorPackage::class);
    }

    public function boot(): void
    {
        if (! self::available()) {
            return;
        }

        try {
            app(CkeditorAssets::class)->registerPackage($this->package());
        } catch (Throwable $e) {
            // Never at the cost of the editor: without the package, the field just has no button.
            Log::warning(Plugin::LOG_PREFIX.'Couldn’t register the CKEditor icon button: '.$e->getMessage());
        }

        Event::listen(HtmlSanitizerConfigResolving::class, function (HtmlSanitizerConfigResolving $event): void {
            $event->config = self::allowIconMarkup($event->config);
        });
    }

    public function package(): CkeditorPackage
    {
        $plugin = Plugin::getInstance();
        $version = substr(md5((string) $plugin->version), 0, 8);
        $styles = [];

        try {
            // The editor draws icons with the web-font classes it stores, so the editing view
            // needs the site's Font Awesome.
            $styles = array_values($plugin->sources->getSource()->getCpCssUrls());
        } catch (Throwable) {
        }

        return new CkeditorPackage(
            namespace: self::PACKAGE,
            url: $plugin->asset('modules/ckeditor-awesemo.js').'?v='.$version,
            pluginNames: [self::PLUGIN_NAME],
            toolbarItems: [self::TOOLBAR_ITEM],
            styles: $styles,
        );
    }

    public static function allowIconMarkup(HtmlSanitizerConfig $config): HtmlSanitizerConfig
    {
        $allowed = $config->getAllowedElements();

        foreach (self::ICON_ELEMENTS as $element) {
            if (! isset($allowed[$element])) {
                $config = $config->allowElement($element, ['class']);
            }
        }

        return $config
            ->allowAttribute('class', self::ICON_ELEMENTS)
            ->allowAttribute('data-awesemo', self::ICON_ELEMENTS)
            ->allowAttribute('aria-hidden', self::ICON_ELEMENTS);
    }
}
