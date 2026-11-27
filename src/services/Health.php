<?php

namespace justinholtweb\awesemo\services;

use Craft;
use craft\helpers\FileHelper;
use craft\helpers\UrlHelper;
use justinholtweb\awesemo\models\HealthIssue;
use justinholtweb\awesemo\models\Settings;
use justinholtweb\awesemo\Plugin;
use yii\base\Component;

/**
 * Everything that quietly goes wrong with Font Awesome on a site, found on purpose.
 *
 * The list is not generic advice. Each check exists because it is a real failure that shows up as
 * "the icons are broken" and nothing more specific: a name that no longer exists, a second copy
 * of the library, a subset that dropped the brands stylesheet, SVG mode with no path data.
 */
class Health extends Component
{
    /** @return HealthIssue[] */
    public function check(): array
    {
        $issues = [];
        $plugin = Plugin::getInstance();
        $settings = $plugin->getSettings();
        $source = $plugin->sources->getSource();
        $catalog = $plugin->catalog;
        $info = $catalog->info();

        // The catalogue
        // ---------------------------------------------------------------------
        if (!$info['built']) {
            $issues[] = new HealthIssue(
                key: 'catalog-missing',
                level: HealthIssue::ERROR,
                title: Craft::t('awesemo', 'No icon catalogue has been built'),
                detail: Craft::t('awesemo', 'Nothing can be searched, and every name is treated as unknown, until Awesemo has read the icon list for this source.'),
                fix: Craft::t('awesemo', 'Build it — it takes a few seconds and one download.'),
                actionUrl: UrlHelper::cpUrl('awesemo/icons'),
                actionLabel: Craft::t('awesemo', 'Build the catalogue'),
            );
        } else {
            $age = time() - (int)$info['builtAt'];

            if ($settings->catalogMaxAge > 0 && $age > $settings->catalogMaxAge) {
                $issues[] = new HealthIssue(
                    key: 'catalog-stale',
                    level: HealthIssue::NOTE,
                    title: Craft::t('awesemo', 'The catalogue was built {days} days ago', ['days' => (int)floor($age / 86400)]),
                    detail: Craft::t('awesemo', 'Font Awesome adds icons in every minor release. A stale catalogue does not break anything — it just cannot find the new ones.'),
                    fix: Craft::t('awesemo', 'Rebuild it from the Icons screen.'),
                    actionUrl: UrlHelper::cpUrl('awesemo/icons'),
                    actionLabel: Craft::t('awesemo', 'Rebuild'),
                );
            }

            if (!$info['hasStyleData']) {
                $issues[] = new HealthIssue(
                    key: 'catalog-from-css',
                    level: HealthIssue::NOTE,
                    title: Craft::t('awesemo', 'This catalogue came from a stylesheet, not from metadata'),
                    detail: Craft::t('awesemo', 'A stylesheet lists names and code points but not which styles each icon comes in, so every icon is listed as solid and SVG mode is unavailable.'),
                    fix: Craft::t('awesemo', 'Point the source at a package with a metadata/ directory — the CDN source always has one.'),
                );
            }
        }

        // The source
        // ---------------------------------------------------------------------
        if ($source->type === Settings::SOURCE_NONE) {
            $issues[] = new HealthIssue(
                key: 'source-none',
                level: HealthIssue::NOTE,
                title: Craft::t('awesemo', 'Awesemo is not loading Font Awesome'),
                detail: Craft::t('awesemo', 'The source is set to “loaded by the site itself”, so icons will only appear if the site’s own CSS includes Font Awesome.'),
            );
        } elseif ($settings->delivery === Settings::DELIVERY_OFF && $settings->mode === Settings::MODE_WEBFONT) {
            $issues[] = new HealthIssue(
                key: 'delivery-off',
                level: HealthIssue::WARNING,
                title: Craft::t('awesemo', 'Delivery is off, and icons render as web font'),
                detail: Craft::t('awesemo', 'Web-font icons need the stylesheet. With delivery off and nothing else loading it, every icon on the site is a blank square.'),
                fix: Craft::t('awesemo', 'Set delivery to automatic, or switch the render mode to inline SVG, which needs no stylesheet.'),
                actionUrl: UrlHelper::cpUrl('settings/plugins/awesemo'),
                actionLabel: Craft::t('awesemo', 'Settings'),
            );
        } else {
            $url = $source->cssUrls[0] ?? $source->jsUrls[0] ?? null;

            if ($url !== null && !$plugin->fetcher->reachable($url)) {
                $issues[] = new HealthIssue(
                    key: 'source-unreachable',
                    level: HealthIssue::ERROR,
                    title: Craft::t('awesemo', 'The stylesheet does not answer'),
                    detail: Craft::t('awesemo', '{url} could not be reached from this server. If it is unreachable from a browser too, every icon on the site is missing right now.', ['url' => $url]),
                    fix: Craft::t('awesemo', 'Check the version number and, for a self-hosted package, the URL the files are served from.'),
                );
            }
        }

        if (!$source->versionIsExact && $source->type === Settings::SOURCE_CDN) {
            $issues[] = new HealthIssue(
                key: 'version-range',
                level: HealthIssue::NOTE,
                title: Craft::t('awesemo', 'The version is a range, not a pin'),
                detail: Craft::t('awesemo', '“{requested}” lets the CDN serve the newest release in that line, which is usually what you want — but the exact version live on the site is whatever it decided today.', ['requested' => $source->requestedVersion]),
                fix: Craft::t('awesemo', 'Build the catalogue to record which version that is, or pin an exact one in settings.'),
            );
        }

        $newer = $plugin->sources->newerVersion();

        if ($newer !== null) {
            $issues[] = new HealthIssue(
                key: 'version-newer',
                level: HealthIssue::NOTE,
                title: Craft::t('awesemo', 'Font Awesome {version} is out', ['version' => $newer]),
                detail: Craft::t('awesemo', 'This site is pinned to {current}.', ['current' => $source->version]),
                fix: Craft::t('awesemo', 'Update the version in settings and rebuild the catalogue.'),
                actionUrl: UrlHelper::cpUrl('settings/plugins/awesemo'),
                actionLabel: Craft::t('awesemo', 'Settings'),
            );
        }

        $newerMajor = $plugin->sources->newerMajor();

        if ($newerMajor !== null) {
            $issues[] = new HealthIssue(
                key: 'version-newer-major',
                level: HealthIssue::NOTE,
                title: Craft::t('awesemo', 'Font Awesome {major} has been released', ['major' => $newerMajor]),
                detail: Craft::t('awesemo', 'This site is on {current}. A new major renames icons and changes defaults, so this is a decision rather than an update — but it is worth knowing about.', ['current' => $source->major]),
                fix: Craft::t('awesemo', 'Change the version in settings, rebuild the catalogue, then run a usage scan: it will list every name the new version no longer has.'),
                actionUrl: UrlHelper::cpUrl('settings/plugins/awesemo'),
                actionLabel: Craft::t('awesemo', 'Settings'),
            );
        }

        // Rendering
        // ---------------------------------------------------------------------
        if (in_array($settings->mode, [Settings::MODE_SVG, Settings::MODE_SPRITE], true) && !$plugin->svg->getHasPathData()) {
            $issues[] = new HealthIssue(
                key: 'svg-no-paths',
                level: HealthIssue::WARNING,
                title: Craft::t('awesemo', 'SVG mode has no path data to draw from'),
                detail: Craft::t('awesemo', 'Icons are falling back to web-font markup, which still works — but the mode setting is doing nothing.'),
                fix: Craft::t('awesemo', 'Rebuild the catalogue from a source with metadata, or switch back to web font.'),
                actionUrl: UrlHelper::cpUrl('awesemo/icons'),
                actionLabel: Craft::t('awesemo', 'Rebuild the catalogue'),
            );
        }

        if ($settings->mode === Settings::MODE_SPRITE) {
            if ($plugin->svg->spriteFile() === null) {
                $issues[] = new HealthIssue(
                    key: 'sprite-missing',
                    level: HealthIssue::ERROR,
                    title: Craft::t('awesemo', 'Sprite mode is on but no sprite has been built'),
                    detail: Craft::t('awesemo', 'Every icon is pointing at a file that does not exist yet.'),
                    fix: Craft::t('awesemo', 'Build it from the Usage screen, or run awesemo/icons/sprite.'),
                    actionUrl: UrlHelper::cpUrl('awesemo/usage'),
                    actionLabel: Craft::t('awesemo', 'Usage'),
                );
            }
        }

        // What the site actually uses
        // ---------------------------------------------------------------------
        $usage = $plugin->usage->cached();

        if ($usage === null) {
            $issues[] = new HealthIssue(
                key: 'usage-never-scanned',
                level: HealthIssue::NOTE,
                title: Craft::t('awesemo', 'Icon usage has never been scanned'),
                detail: Craft::t('awesemo', 'A scan finds every icon name in your templates and content, including the ones that no longer exist.'),
                actionUrl: UrlHelper::cpUrl('awesemo/usage'),
                actionLabel: Craft::t('awesemo', 'Scan now'),
            );
        } else {
            $unknown = $usage['unknown'] ?? [];

            if ($unknown) {
                $issues[] = new HealthIssue(
                    key: 'unknown-icons',
                    level: HealthIssue::WARNING,
                    title: Craft::t('awesemo', '{count} icon names on this site do not exist', ['count' => count($unknown)]),
                    detail: Craft::t('awesemo', 'Each of these renders as an empty space. Usually a typo, a Pro-only icon on a free source, or a name Font Awesome retired.'),
                    fix: Craft::t('awesemo', 'The Usage screen shows every template and entry each one is written in.'),
                    actionUrl: UrlHelper::cpUrl('awesemo/usage'),
                    actionLabel: Craft::t('awesemo', 'Usage'),
                    items: array_slice($unknown, 0, 40),
                );
            }

            $issues[] = $this->checkSubsetCoverage($usage);
        }

        // Duplicates
        // ---------------------------------------------------------------------
        $duplicates = $this->foreignReferencesInTemplates();

        if ($duplicates && $source->getIsDelivering()) {
            $issues[] = new HealthIssue(
                key: 'duplicate-fontawesome',
                level: $settings->dedupe ? HealthIssue::NOTE : HealthIssue::WARNING,
                title: Craft::t('awesemo', 'Another copy of Font Awesome is referenced in {count} template(s)', ['count' => count($duplicates)]),
                detail: $settings->dedupe
                    ? Craft::t('awesemo', 'Awesemo is stripping these from the response, so nothing is broken — but the tags are still in the templates.')
                    : Craft::t('awesemo', 'Two copies of Font Awesome on one page means the last one loaded owns the class names, and icons from the other version go blank.'),
                fix: Craft::t('awesemo', 'Remove the tag from the template, or turn on duplicate removal in settings.'),
                items: array_slice($duplicates, 0, 20),
            );
        }

        // Housekeeping
        // ---------------------------------------------------------------------
        if (!$settings->allowCustomIcons && $plugin->customIcons->all()) {
            $issues[] = new HealthIssue(
                key: 'custom-disabled',
                level: HealthIssue::WARNING,
                title: Craft::t('awesemo', 'Custom icons are switched off, and this site has some'),
                detail: Craft::t('awesemo', 'Anywhere one of them is used now renders nothing.'),
                fix: Craft::t('awesemo', 'Turn custom icons back on, or delete the uploads.'),
                actionUrl: UrlHelper::cpUrl('settings/plugins/awesemo'),
                actionLabel: Craft::t('awesemo', 'Settings'),
            );
        }

        // Passing checks report themselves as OK, so "nothing to report" means nothing worse.
        if (!array_filter($issues, static fn(HealthIssue $issue) => $issue->level !== HealthIssue::OK)) {
            $issues[] = new HealthIssue(
                key: 'all-clear',
                level: HealthIssue::OK,
                title: Craft::t('awesemo', 'Nothing to report'),
                detail: Craft::t('awesemo', '{label}, {count} icons in the catalogue, and every name the site uses resolves.', [
                    'label' => $source->label,
                    'count' => $info['icons'],
                ]),
            );
        }

        return $issues;
    }

    /**
     * The check nobody thinks to do: a stylesheet subset that does not include the styles the
     * site's own icons need. Loading `solid` only and then using `fa-brands fa-github` is a blank
     * square with no error anywhere.
     */
    private function checkSubsetCoverage(array $usage): HealthIssue
    {
        $settings = Plugin::getInstance()->getSettings();
        $files = $settings->cssFiles;

        if (in_array('all', $files, true) || $settings->mode !== Settings::MODE_WEBFONT) {
            return new HealthIssue(
                key: 'subset-coverage',
                level: HealthIssue::OK,
                title: Craft::t('awesemo', 'Every style the site uses is being loaded'),
            );
        }

        $missing = [];

        foreach ($usage['icons'] ?? [] as $entry) {
            $style = (string)($entry['style'] ?? '');

            if ($style !== '' && $style !== 'custom' && !in_array($style, $files, true)) {
                $missing[$style] = true;
            }
        }

        if (!$missing) {
            return new HealthIssue(
                key: 'subset-coverage',
                level: HealthIssue::OK,
                title: Craft::t('awesemo', 'Every style the site uses is being loaded'),
            );
        }

        return new HealthIssue(
            key: 'subset-coverage',
            level: HealthIssue::ERROR,
            title: Craft::t('awesemo', 'The site uses styles the stylesheet subset does not include'),
            detail: Craft::t('awesemo', 'Icons in these styles have no font file to draw from and render blank.'),
            fix: Craft::t('awesemo', 'Add them to the stylesheet list in settings, or load all.css.'),
            actionUrl: UrlHelper::cpUrl('settings/plugins/awesemo'),
            actionLabel: Craft::t('awesemo', 'Settings'),
            items: array_keys($missing),
        );
    }

    /** @return string[] Template paths that link to a Font Awesome that is not ours. */
    private function foreignReferencesInTemplates(): array
    {
        $path = Craft::$app->getPath()->getSiteTemplatesPath();

        if (!is_dir($path)) {
            return [];
        }

        $found = [];

        foreach (FileHelper::findFiles($path, ['only' => ['*.twig', '*.html', '*.htm'], 'except' => ['/node_modules/', '/vendor/']]) as $file) {
            $contents = (string)@file_get_contents($file);

            if ($contents === '' || !preg_match('~(font-?awesome|kit\.fontawesome\.com)~i', $contents)) {
                continue;
            }

            // Only a tag that loads something counts. A comment mentioning Font Awesome, or a
            // class name, is not a second copy.
            if (preg_match('~<(link|script)\b[^>]*(href|src)\s*=\s*["\'][^"\']*(font-?awesome|kit\.fontawesome\.com)[^"\']*["\']~i', $contents)) {
                $found[] = ltrim(str_replace($path, '', $file), '/\\');
            }
        }

        return $found;
    }
}
