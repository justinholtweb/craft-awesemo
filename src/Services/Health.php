<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Services;

use CraftCms\Cms\Support\Facades\Path;
use CraftCms\Cms\Support\Url;
use JustinHoltWeb\Awesemo\Models\HealthIssue;
use JustinHoltWeb\Awesemo\Models\Settings;
use JustinHoltWeb\Awesemo\Plugin;
use Symfony\Component\Finder\Finder;

use function CraftCms\Cms\t;

/**
 * Everything that quietly goes wrong with Font Awesome on a site, found on purpose.
 *
 * The list is not generic advice. Each check exists because it is a real failure that shows up as
 * "the icons are broken" and nothing more specific: a name that no longer exists, a second copy
 * of the library, a subset that dropped the brands stylesheet, SVG mode with no path data.
 */
class Health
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
        if (! $info['built']) {
            $issues[] = new HealthIssue(
                key: 'catalog-missing',
                level: HealthIssue::ERROR,
                title: t('No icon catalogue has been built', category: 'awesemo'),
                detail: t('Nothing can be searched, and every name is treated as unknown, until Awesemo has read the icon list for this source.', category: 'awesemo'),
                fix: t('Build it — it takes a few seconds and one download.', category: 'awesemo'),
                actionUrl: Url::cpUrl('awesemo/icons'),
                actionLabel: t('Build the catalogue', category: 'awesemo'),
            );
        } else {
            $age = time() - (int) $info['builtAt'];

            if ($settings->catalogMaxAge > 0 && $age > $settings->catalogMaxAge) {
                $issues[] = new HealthIssue(
                    key: 'catalog-stale',
                    level: HealthIssue::NOTE,
                    title: t('The catalogue was built {days} days ago', ['days' => (int) floor($age / 86400)], category: 'awesemo'),
                    detail: t('Font Awesome adds icons in every minor release. A stale catalogue does not break anything — it just cannot find the new ones.', category: 'awesemo'),
                    fix: t('Rebuild it from the Icons screen.', category: 'awesemo'),
                    actionUrl: Url::cpUrl('awesemo/icons'),
                    actionLabel: t('Rebuild', category: 'awesemo'),
                );
            }

            if (! $info['hasStyleData']) {
                $issues[] = new HealthIssue(
                    key: 'catalog-from-css',
                    level: HealthIssue::NOTE,
                    title: t('This catalogue came from a stylesheet, not from metadata', category: 'awesemo'),
                    detail: t('A stylesheet lists names and code points but not which styles each icon comes in, so every icon is listed as solid and SVG mode is unavailable.', category: 'awesemo'),
                    fix: t('Point the source at a package with a metadata/ directory — the CDN source always has one.', category: 'awesemo'),
                );
            }
        }

        // The source
        // ---------------------------------------------------------------------
        if ($source->type === Settings::SOURCE_NONE) {
            $issues[] = new HealthIssue(
                key: 'source-none',
                level: HealthIssue::NOTE,
                title: t('Awesemo is not loading Font Awesome', category: 'awesemo'),
                detail: t('The source is set to “loaded by the site itself”, so icons will only appear if the site’s own CSS includes Font Awesome.', category: 'awesemo'),
            );
        } elseif ($settings->delivery === Settings::DELIVERY_OFF && $settings->mode === Settings::MODE_WEBFONT) {
            $issues[] = new HealthIssue(
                key: 'delivery-off',
                level: HealthIssue::WARNING,
                title: t('Delivery is off, and icons render as web font', category: 'awesemo'),
                detail: t('Web-font icons need the stylesheet. With delivery off and nothing else loading it, every icon on the site is a blank square.', category: 'awesemo'),
                fix: t('Set delivery to automatic, or switch the render mode to inline SVG, which needs no stylesheet.', category: 'awesemo'),
                actionUrl: Url::cpUrl('settings/plugins/awesemo'),
                actionLabel: t('Settings', category: 'awesemo'),
            );
        } else {
            $url = $source->cssUrls[0] ?? $source->jsUrls[0] ?? null;

            if ($url !== null && ! $plugin->fetcher->reachable($url)) {
                $issues[] = new HealthIssue(
                    key: 'source-unreachable',
                    level: HealthIssue::ERROR,
                    title: t('The stylesheet does not answer', category: 'awesemo'),
                    detail: t('{url} could not be reached from this server. If it is unreachable from a browser too, every icon on the site is missing right now.', ['url' => $url], category: 'awesemo'),
                    fix: t('Check the version number and, for a self-hosted package, the URL the files are served from.', category: 'awesemo'),
                );
            }
        }

        if (! $source->versionIsExact && $source->type === Settings::SOURCE_CDN) {
            $issues[] = new HealthIssue(
                key: 'version-range',
                level: HealthIssue::NOTE,
                title: t('The version is a range, not a pin', category: 'awesemo'),
                detail: t('“{requested}” lets the CDN serve the newest release in that line, which is usually what you want — but the exact version live on the site is whatever it decided today.', ['requested' => $source->requestedVersion], category: 'awesemo'),
                fix: t('Build the catalogue to record which version that is, or pin an exact one in settings.', category: 'awesemo'),
            );
        }

        $newer = $plugin->sources->newerVersion();

        if ($newer !== null) {
            $issues[] = new HealthIssue(
                key: 'version-newer',
                level: HealthIssue::NOTE,
                title: t('Font Awesome {version} is out', ['version' => $newer], category: 'awesemo'),
                detail: t('This site is pinned to {current}.', ['current' => $source->version], category: 'awesemo'),
                fix: t('Update the version in settings and rebuild the catalogue.', category: 'awesemo'),
                actionUrl: Url::cpUrl('settings/plugins/awesemo'),
                actionLabel: t('Settings', category: 'awesemo'),
            );
        }

        $newerMajor = $plugin->sources->newerMajor();

        if ($newerMajor !== null) {
            $issues[] = new HealthIssue(
                key: 'version-newer-major',
                level: HealthIssue::NOTE,
                title: t('Font Awesome {major} has been released', ['major' => $newerMajor], category: 'awesemo'),
                detail: t('This site is on {current}. A new major renames icons and changes defaults, so this is a decision rather than an update — but it is worth knowing about.', ['current' => $source->major], category: 'awesemo'),
                fix: t('Change the version in settings, rebuild the catalogue, then run a usage scan: it will list every name the new version no longer has.', category: 'awesemo'),
                actionUrl: Url::cpUrl('settings/plugins/awesemo'),
                actionLabel: t('Settings', category: 'awesemo'),
            );
        }

        // Rendering
        // ---------------------------------------------------------------------
        if (in_array($settings->mode, [Settings::MODE_SVG, Settings::MODE_SPRITE], true) && ! $plugin->svg->getHasPathData()) {
            $issues[] = new HealthIssue(
                key: 'svg-no-paths',
                level: HealthIssue::WARNING,
                title: t('SVG mode has no path data to draw from', category: 'awesemo'),
                detail: t('Icons are falling back to web-font markup, which still works — but the mode setting is doing nothing.', category: 'awesemo'),
                fix: t('Rebuild the catalogue from a source with metadata, or switch back to web font.', category: 'awesemo'),
                actionUrl: Url::cpUrl('awesemo/icons'),
                actionLabel: t('Rebuild the catalogue', category: 'awesemo'),
            );
        }

        if ($settings->mode === Settings::MODE_SPRITE) {
            if ($plugin->svg->spriteFile() === null) {
                $issues[] = new HealthIssue(
                    key: 'sprite-missing',
                    level: HealthIssue::ERROR,
                    title: t('Sprite mode is on but no sprite has been built', category: 'awesemo'),
                    detail: t('Every icon is pointing at a file that does not exist yet.', category: 'awesemo'),
                    fix: t('Build it from the Usage screen, or run awesemo/icons/sprite.', category: 'awesemo'),
                    actionUrl: Url::cpUrl('awesemo/usage'),
                    actionLabel: t('Usage', category: 'awesemo'),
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
                title: t('Icon usage has never been scanned', category: 'awesemo'),
                detail: t('A scan finds every icon name in your templates and content, including the ones that no longer exist.', category: 'awesemo'),
                actionUrl: Url::cpUrl('awesemo/usage'),
                actionLabel: t('Scan now', category: 'awesemo'),
            );
        } else {
            $unknown = $usage['unknown'] ?? [];

            if ($unknown) {
                $issues[] = new HealthIssue(
                    key: 'unknown-icons',
                    level: HealthIssue::WARNING,
                    title: t('{count} icon names on this site do not exist', ['count' => count($unknown)], category: 'awesemo'),
                    detail: t('Each of these renders as an empty space. Usually a typo, a Pro-only icon on a free source, or a name Font Awesome retired.', category: 'awesemo'),
                    fix: t('The Usage screen shows every template and entry each one is written in.', category: 'awesemo'),
                    actionUrl: Url::cpUrl('awesemo/usage'),
                    actionLabel: t('Usage', category: 'awesemo'),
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
                title: t('Another copy of Font Awesome is referenced in {count} template(s)', ['count' => count($duplicates)], category: 'awesemo'),
                detail: $settings->dedupe
                    ? t('Awesemo is stripping these from the response, so nothing is broken — but the tags are still in the templates.', category: 'awesemo')
                    : t('Two copies of Font Awesome on one page means the last one loaded owns the class names, and icons from the other version go blank.', category: 'awesemo'),
                fix: t('Remove the tag from the template, or turn on duplicate removal in settings.', category: 'awesemo'),
                items: array_slice($duplicates, 0, 20),
            );
        }

        // Housekeeping
        // ---------------------------------------------------------------------
        if (! $settings->allowCustomIcons && $plugin->customIcons->all()) {
            $issues[] = new HealthIssue(
                key: 'custom-disabled',
                level: HealthIssue::WARNING,
                title: t('Custom icons are switched off, and this site has some', category: 'awesemo'),
                detail: t('Anywhere one of them is used now renders nothing.', category: 'awesemo'),
                fix: t('Turn custom icons back on, or delete the uploads.', category: 'awesemo'),
                actionUrl: Url::cpUrl('settings/plugins/awesemo'),
                actionLabel: t('Settings', category: 'awesemo'),
            );
        }

        // Passing checks report themselves as OK, so "nothing to report" means nothing worse.
        if (! array_filter($issues, static fn (HealthIssue $issue) => $issue->level !== HealthIssue::OK)) {
            $issues[] = new HealthIssue(
                key: 'all-clear',
                level: HealthIssue::OK,
                title: t('Nothing to report', category: 'awesemo'),
                detail: t('{label}, {count} icons in the catalogue, and every name the site uses resolves.', [
                    'label' => $source->label,
                    'count' => $info['icons'],
                ], category: 'awesemo'),
            );
        }

        return $issues;
    }

    /**
     * The check nobody thinks to do: a stylesheet subset that does not include the styles the
     * site's own icons need. Loading `solid` only and then using `fa-brands fa-github` is a blank
     * square with no error anywhere.
     *
     * @param  array<string, mixed>  $usage
     */
    private function checkSubsetCoverage(array $usage): HealthIssue
    {
        $settings = Plugin::getInstance()->getSettings();
        $files = $settings->cssFiles;

        if (in_array('all', $files, true) || $settings->mode !== Settings::MODE_WEBFONT) {
            return new HealthIssue(
                key: 'subset-coverage',
                level: HealthIssue::OK,
                title: t('Every style the site uses is being loaded', category: 'awesemo'),
            );
        }

        $missing = [];

        foreach ($usage['icons'] ?? [] as $entry) {
            $style = (string) ($entry['style'] ?? '');

            if ($style !== '' && $style !== 'custom' && ! in_array($style, $files, true)) {
                $missing[$style] = true;
            }
        }

        if (! $missing) {
            return new HealthIssue(
                key: 'subset-coverage',
                level: HealthIssue::OK,
                title: t('Every style the site uses is being loaded', category: 'awesemo'),
            );
        }

        return new HealthIssue(
            key: 'subset-coverage',
            level: HealthIssue::ERROR,
            title: t('The site uses styles the stylesheet subset does not include', category: 'awesemo'),
            detail: t('Icons in these styles have no font file to draw from and render blank.', category: 'awesemo'),
            fix: t('Add them to the stylesheet list in settings, or load all.css.', category: 'awesemo'),
            actionUrl: Url::cpUrl('settings/plugins/awesemo'),
            actionLabel: t('Settings', category: 'awesemo'),
            items: array_keys($missing),
        );
    }

    /** @return string[] Template paths that link to a Font Awesome that is not ours. */
    private function foreignReferencesInTemplates(): array
    {
        $path = Path::siteTemplates();

        if (! is_dir($path)) {
            return [];
        }

        $found = [];

        foreach ((new Finder)->files()->in($path)->name(['*.twig', '*.html', '*.htm', '*.blade.php'])->exclude(['node_modules', 'vendor'])->ignoreDotFiles(true) as $info) {
            $file = $info->getPathname();
            $contents = (string) @file_get_contents($file);

            if ($contents === '' || ! preg_match('~(font-?awesome|kit\.fontawesome\.com)~i', $contents)) {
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
