<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Ui;

use CraftCms\Cms\Ui\Controls\Choice;
use CraftCms\Cms\Ui\Controls\IconPicker;
use CraftCms\Cms\Ui\Controls\Lightswitch;
use CraftCms\Cms\Ui\Controls\Number;
use CraftCms\Cms\Ui\Controls\Text;
use CraftCms\Cms\Ui\Controls\Textarea;
use CraftCms\Cms\Ui\Enums\ChoicePresentation;
use CraftCms\Cms\Ui\Nodes\Field;
use CraftCms\Cms\Ui\Nodes\Heading;
use CraftCms\Cms\Ui\Nodes\MarkdownContent;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\Ui\UiContext;
use JustinHoltWeb\Awesemo\Models\Settings;
use JustinHoltWeb\Awesemo\Services\Catalog;
use JustinHoltWeb\Awesemo\Services\Sources;
use Throwable;

use function CraftCms\Cms\t;

/**
 * Awesemo's settings screen, built from Craft 6's Ui toolkit.
 *
 * The source picker is reactive: switching it refreshes the form, and only that source's own
 * fields are shown — the same toggling the Craft 5 screen did with `toggle: true`. Hidden fields
 * keep their values, so switching back and forth loses nothing.
 *
 * Nothing is marked required. A required rule makes saving fail wholesale, so a fresh install
 * could not save *any* setting until that one field was filled in.
 */
final class SettingsForm
{
    public static function make(Settings $settings, Sources $sources, Catalog $catalog, ?UiContext $context = null): Ui
    {
        $values = $context?->values['settings'] ?? [];
        $source = (string) ($values['source'] ?? $settings->source);

        return Ui::make([
            ...self::source($settings, $sources, $catalog, $source),
            ...self::delivery($settings),
            ...self::rendering(),
            ...self::catalogue(),
            ...self::controlPanel(),
        ]);
    }

    /** @return list<mixed> */
    private static function source(Settings $settings, Sources $sources, Catalog $catalog, string $source): array
    {
        $nodes = [
            Heading::make('awesemo-source', t('Where Font Awesome comes from', category: 'awesemo')),
            Field::make(t('Source', category: 'awesemo'), Choice::make('source')->reactive()->withoutPlaceholder()->options([
                ['label' => t('CDN (free)', category: 'awesemo'), 'value' => Settings::SOURCE_CDN],
                ['label' => t('Font Awesome kit', category: 'awesemo'), 'value' => Settings::SOURCE_KIT],
                ['label' => t('Self-hosted files', category: 'awesemo'), 'value' => Settings::SOURCE_LOCAL],
                ['label' => t('Loaded by the site itself', category: 'awesemo'), 'value' => Settings::SOURCE_NONE],
            ]))->instructions(t('One place decides which Font Awesome this site is on. Everything else — the picker, the class names it writes, the health checks — follows from this.', category: 'awesemo')),

            Field::make(t('CDN', category: 'awesemo'), Choice::make('cdnProvider')->withoutPlaceholder()->options([
                ['label' => 'jsDelivr', 'value' => 'jsdelivr'],
                ['label' => 'cdnjs', 'value' => 'cdnjs'],
            ]))->instructions(t('Icon metadata — search terms, styles, SVG paths — is only published on jsDelivr, and cdnjs URLs need an exact version.', category: 'awesemo'))
                ->visible($source === Settings::SOURCE_CDN),

            Field::make(t('Kit code', category: 'awesemo'), Text::make('kitCode')->monospace()->placeholder('abc123def4'))
                ->instructions(t('The code on its own — the `abc123def4` in `https://kit.fontawesome.com/abc123def4.js`. An environment variable such as `$FONTAWESOME_KIT` works too.', category: 'awesemo'))
                ->visible($source === Settings::SOURCE_KIT),

            Field::make(t('Package path', category: 'awesemo'), Text::make('localPath')->monospace()->placeholder('@webroot/fontawesome'))
                ->instructions(t('The unzipped Font Awesome package — the directory holding `css/`, `webfonts/` and, for search and SVG mode, `metadata/`. Aliases and environment variables work.', category: 'awesemo'))
                ->visible($source === Settings::SOURCE_LOCAL),

            Field::make(t('Package URL', category: 'awesemo'), Text::make('localUrl')->monospace()->placeholder('/fontawesome'))
                ->instructions(t('The URL that directory is served from.', category: 'awesemo'))
                ->visible($source === Settings::SOURCE_LOCAL),

            Field::make(t('Version', category: 'awesemo'), Text::make('version')->size(12)->placeholder('6'))
                ->instructions(t('A line like `6`, or an exact release like `6.7.2`. A line keeps up with patch releases on its own; an exact version never moves.', category: 'awesemo')),
        ];

        $published = self::publishedVersions($sources);

        if ($published !== '') {
            $nodes[] = MarkdownContent::make('awesemo-versions', $published);
        }

        $nodes[] = MarkdownContent::make('awesemo-resolves', self::resolvesTo($settings, $sources, $catalog));

        return $nodes;
    }

    /** @return list<mixed> */
    private static function delivery(Settings $settings): array
    {
        return [
            Heading::make('awesemo-delivery', t('Delivery', category: 'awesemo')),
            Field::make(t('Load Font Awesome', category: 'awesemo'), Choice::make('delivery')->withoutPlaceholder()->options([
                ['label' => t('Automatically, on every page', category: 'awesemo'), 'value' => Settings::DELIVERY_AUTO],
                ['label' => t('Only where a template calls awesemo.head()', category: 'awesemo'), 'value' => Settings::DELIVERY_MANUAL],
                ['label' => t('Never', category: 'awesemo'), 'value' => Settings::DELIVERY_OFF],
            ])),
            Field::make(t('Stylesheets', category: 'awesemo'), Choice::make('cssFiles')
                ->multiple()
                ->presentation(ChoicePresentation::Checkboxes)
                ->options([
                    ['label' => t('all — everything', category: 'awesemo'), 'value' => 'all'],
                    ['label' => 'solid', 'value' => 'solid'],
                    ['label' => 'regular', 'value' => 'regular'],
                    ['label' => 'brands', 'value' => 'brands'],
                ]))->instructions(t('Loading less is faster, and loading less than the site uses is a page of blank squares — the health screen checks which styles your content actually needs.', category: 'awesemo')),
            Field::make(t('Remove other copies of Font Awesome', category: 'awesemo'), Lightswitch::make('dedupe'))
                ->instructions(t('Strips Font Awesome stylesheets and kit scripts that something else put on the page. Two copies means the last one loaded owns the class names, and icons from the other version go blank.', category: 'awesemo')),
            Field::make(t('Preload the stylesheet', category: 'awesemo'), Lightswitch::make('preload')),
            Field::make(t('Use Subresource Integrity', category: 'awesemo'), Lightswitch::make('sri'))
                ->instructions(t('Adds an `integrity` hash to the stylesheet tag where the CDN publishes one.', category: 'awesemo')),
            Field::make(t('Load the v4 shim stylesheet', category: 'awesemo'), Lightswitch::make('loadV4Shim'))
                ->instructions(t('For v4 markup Awesemo never sees — in a third-party template, or in JavaScript. Names written through Awesemo are resolved without it.', category: 'awesemo')),
        ];
    }

    /** @return list<mixed> */
    private static function rendering(): array
    {
        $options = static fn (array $values): array => array_map(static fn (string $v) => ['label' => $v, 'value' => $v], $values);

        return [
            Heading::make('awesemo-rendering', t('Rendering', category: 'awesemo')),
            Field::make(t('Render icons as', category: 'awesemo'), Choice::make('mode')->withoutPlaceholder()->options([
                ['label' => t('Web font — <i class="fa-solid fa-user">', category: 'awesemo'), 'value' => Settings::MODE_WEBFONT],
                ['label' => t('Inline SVG — no stylesheet, no font download', category: 'awesemo'), 'value' => Settings::MODE_SVG],
                ['label' => t('Sprite — one file, referenced by <use>', category: 'awesemo'), 'value' => Settings::MODE_SPRITE],
            ]))->instructions(t('SVG and sprite modes need a catalogue built from metadata; without path data they fall back to the web font rather than rendering nothing.', category: 'awesemo')),
            Field::make(t('Default style', category: 'awesemo'), Choice::make('defaultStyle')->withoutPlaceholder()->options($options(['solid', 'regular', 'light', 'thin', 'duotone'])))
                ->instructions(t('What `awesemo(\'user\')` means when nobody said which style.', category: 'awesemo')),
            Field::make(t('Default family', category: 'awesemo'), Choice::make('defaultFamily')->withoutPlaceholder()->options($options(['classic', 'sharp', 'duotone', 'sharp-duotone']))),
            Field::make(t('Resolve old names', category: 'awesemo'), Lightswitch::make('resolveLegacyNames'))
                ->instructions(t('Turns v4 and v5 names into their modern equivalents — `fa fa-thumbs-o-up` renders as `fa-regular fa-thumbs-up` instead of nothing.', category: 'awesemo')),
            Field::make(t('Fallback icon', category: 'awesemo'), Text::make('fallbackIcon')->placeholder('solid:circle-question'))
                ->instructions(t('Rendered when a name resolves to nothing. Leave empty to render nothing at all.', category: 'awesemo')),
            Field::make(t('Register a global icon() function', category: 'awesemo'), Lightswitch::make('registerIconFunction'))
                ->instructions(t('`icon(\'user\')` as well as `awesemo(\'user\')`. Off by default — it is a common name, and a site with its own `icon()` macro would find this one shadowing it.', category: 'awesemo')),
            Field::make(t('Serve the sprite', category: 'awesemo'), Lightswitch::make('spriteRoute'))
                ->instructions(t('Adds `/awesemo/sprite.svg` to the site’s routes. Needed by sprite mode.', category: 'awesemo')),
        ];
    }

    /** @return list<mixed> */
    private static function catalogue(): array
    {
        return [
            Heading::make('awesemo-catalogue', t('Catalogue', category: 'awesemo')),
            Field::make(t('Allow custom icons', category: 'awesemo'), Lightswitch::make('allowCustomIcons'))
                ->instructions(t('Lets editors upload SVGs and use them alongside Font Awesome’s.', category: 'awesemo')),
            Field::make(t('Log unknown icon names', category: 'awesemo'), Lightswitch::make('warnOnUnknownIcons')),
            Field::make(t('Catalogue is stale after', category: 'awesemo'), Number::make('catalogMaxAge')->size(10))
                ->instructions(t('Seconds. Decides what the health screen calls stale, and when the scheduled refresh rebuilds.', category: 'awesemo')),
            Field::make(t('Refresh a stale catalogue on a schedule', category: 'awesemo'), Lightswitch::make('scheduleCatalogRefresh'))
                ->instructions(t('Once a week, Laravel’s scheduler rebuilds the catalogue if it is older than the age above, so patch releases of a version line arrive on their own. Needs `php artisan schedule:run` in cron.', category: 'awesemo')),
        ];
    }

    /** @return list<mixed> */
    private static function controlPanel(): array
    {
        return [
            Heading::make('awesemo-nav', t('Control panel', category: 'awesemo'))
                ->description(t('How Awesemo appears in the control panel’s sidebar. An override set in Settings → Control Panel Navigation takes precedence.', category: 'awesemo')),
            Field::make(t('Sidebar label', category: 'awesemo'), Text::make('navLabel')->placeholder('Awesemo')->maxLength(64))
                ->instructions(t('Leave empty for “Awesemo”.', category: 'awesemo')),
            Field::make(t('Sidebar icon', category: 'awesemo'), IconPicker::make('navIcon'))
                ->instructions(t('Leave empty for Awesemo’s own icon.', category: 'awesemo')),
            Field::make(t('Custom SVG icon', category: 'awesemo'), Textarea::make('navIconSvg')->rows(4)->monospace())
                ->instructions(t('Optional. Paste one `<svg>` element to use instead of the icon above. It’s sanitised every time it’s drawn; a single-colour icon using `currentColor` matches the rest of the sidebar.', category: 'awesemo')),
        ];
    }

    /** Published versions by major, from jsDelivr (cached by Sources). Never worth breaking the screen over. */
    private static function publishedVersions(Sources $sources): string
    {
        try {
            $versions = $sources->availableVersions();
        } catch (Throwable) {
            return '';
        }

        $lines = [];

        foreach ($versions as $major => $list) {
            $lines[] = '**'.$major.'**: '.implode(', ', array_slice(array_map('strval', (array) $list), 0, 4));
        }

        return $lines === [] ? '' : t('Published versions', category: 'awesemo').' — '.implode(' · ', $lines);
    }

    /** What the saved settings actually load, and whether there is a catalogue for it. */
    private static function resolvesTo(Settings $settings, Sources $sources, Catalog $catalog): string
    {
        try {
            $resolved = $sources->forSettings($settings);
            $info = $catalog->info();
        } catch (Throwable $e) {
            return t('Couldn’t work out what these settings load: {message}', ['message' => $e->getMessage()], category: 'awesemo');
        }

        $lines = ['**'.t('Resolves to', category: 'awesemo').'** '.$resolved->label];

        foreach ([...$resolved->cssUrls, ...$resolved->jsUrls] as $url) {
            $lines[] = '`'.$url.'`';
        }

        $lines[] = $info['built']
            ? t('{count} icons catalogued.', ['count' => $info['icons']], category: 'awesemo')
            : t('No catalogue built yet — visit Awesemo → Icons to build one.', category: 'awesemo');

        foreach ($resolved->notes as $note) {
            $lines[] = '> '.$note;
        }

        return implode("  \n", $lines);
    }
}
