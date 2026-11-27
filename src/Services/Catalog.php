<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Services;

use CraftCms\Cms\Support\Json;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use JustinHoltWeb\Awesemo\Events\CatalogBuilt;
use JustinHoltWeb\Awesemo\Helpers\Names;
use JustinHoltWeb\Awesemo\Models\IconDefinition;
use JustinHoltWeb\Awesemo\Models\Settings;
use JustinHoltWeb\Awesemo\Models\Source;
use JustinHoltWeb\Awesemo\Plugin;
use RuntimeException;
use Symfony\Component\Yaml\Yaml;

/**
 * The icon catalogue: what exists, what it is called, and what it looks like.
 *
 * Built once per source and written to `storage/awesemo/` as three files, because the three
 * readers want wildly different amounts of it:
 *
 *   - `runtime-<key>.json`  — name → styles, aliases, shims. Tens of KB. Read on *every* request
 *                             that renders an icon, so it holds nothing a renderer cannot use.
 *   - `catalog-<key>.json`  — labels, search terms, categories. Hundreds of KB. Read by the CP
 *                             picker and the console, never by a front-end request.
 *   - `paths-<key>.json`    — SVG path data. Megabytes. Read only when {@see Svg} misses its
 *                             subset, which happens once per icon per site and never again.
 *
 * `<key>` hashes the source config, so changing version or kit builds a new catalogue beside the
 * old one rather than mutating it — and changing back costs nothing.
 *
 * All three are also kept in the database by {@see Artifacts}, so a new container on an
 * ephemeral host restores them instead of having no catalogue at all.
 */
class Catalog
{
    /** Compact style letters used in the runtime index. */
    public const STYLE_LETTERS = [
        'solid' => 's',
        'regular' => 'r',
        'light' => 'l',
        'thin' => 't',
        'duotone' => 'd',
        'brands' => 'b',
    ];

    /** @var array<string, mixed> array> */
    private array $loaded = [];

    // Paths
    // -------------------------------------------------------------------------

    public function getStoragePath(bool $create = true): string
    {
        return $this->artifacts()->getStoragePath($create);
    }

    public function fileName(string $kind, ?string $key = null): string
    {
        $key ??= Plugin::getInstance()->sources->getSource()->getKey();

        return $kind.'-'.$key.'.json';
    }

    public function filePath(string $kind, ?string $key = null): string
    {
        return $this->artifacts()->path($this->fileName($kind, $key));
    }

    /** The local file for one artifact, restored from the database if this server lacks it. */
    public function localFile(string $kind, ?string $key = null): ?string
    {
        return $this->artifacts()->local($this->fileName($kind, $key));
    }

    public function getIsBuilt(?string $key = null): bool
    {
        return $this->localFile('runtime', $key) !== null;
    }

    // Reading
    // -------------------------------------------------------------------------

    /**
     * The small index every render goes through.
     *
     * @return array{v?: string, built?: int, i?: array<string, string>, a?: array<string, string>, s?: array<string, string>, paths?: bool, sd?: bool} Empty when nothing is built.
     */
    public function runtime(?string $key = null): array
    {
        return $this->read('runtime', $key) + [
            'v' => '', 'built' => 0, 'i' => [], 'a' => [], 's' => [], 'paths' => false, 'sd' => false,
        ];
    }

    /** Whether this catalogue's style lists can be trusted to say an icon is *not* in a style. */
    public function getHasStyleData(): bool
    {
        return (bool) $this->runtime()['sd'];
    }

    /**
     * The full catalogue, for search and the CP.
     *
     * @return array<string, mixed>
     */
    public function full(?string $key = null): array
    {
        return $this->read('catalog', $key) + ['icons' => [], 'version' => '', 'built' => 0, 'source' => '', 'from' => ''];
    }

    /**
     * Read one artifact, once.
     *
     * Through Craft's cache with a file dependency: the decode is the expensive part, the file
     * only changes when someone rebuilds, and a stale read here would mean icons quietly
     * disappearing after a version change.
     *
     * @return array<string, mixed>
     */
    private function read(string $kind, ?string $key = null): array
    {
        $key ??= Plugin::getInstance()->sources->getSource()->getKey();
        $memo = $kind.':'.$key;

        if (isset($this->loaded[$memo])) {
            return $this->loaded[$memo];
        }

        $file = $this->localFile($kind, $key);

        if ($file === null) {
            return $this->loaded[$memo] = [];
        }

        // Decoded once per request. Not put in Laravel's cache: on a database or Redis store a
        // decoded catalogue costs more to fetch than the local file costs to parse.
        $data = Json::decodeIfJson((string) file_get_contents($file));

        return $this->loaded[$memo] = is_array($data) ? $data : [];
    }

    public function forget(): void
    {
        $this->loaded = [];
        $this->artifacts()->forget();
    }

    // Lookups
    // -------------------------------------------------------------------------

    /** @return string[] The styles this icon exists in, or [] when the catalogue has never heard of it. */
    public function stylesFor(string $name): array
    {
        $letters = $this->runtime()['i'][$name] ?? null;

        if (! is_string($letters) || $letters === '') {
            return [];
        }

        $flipped = array_flip(self::STYLE_LETTERS);
        $styles = [];

        foreach (str_split($letters) as $letter) {
            if (isset($flipped[$letter])) {
                $styles[] = $flipped[$letter];
            }
        }

        return $styles;
    }

    public function has(string $name): bool
    {
        return isset($this->runtime()['i'][$name]);
    }

    /** An alias — a name Font Awesome renamed or accepts as a synonym — resolved to the real one. */
    public function aliasTarget(string $name): ?string
    {
        $target = $this->runtime()['a'][$name] ?? null;

        return is_string($target) && $target !== '' ? $target : null;
    }

    /**
     * A v4/v5 name resolved through the shim table.
     *
     * @return array{family: string, style: string, name: string}|null
     */
    public function shim(string $name): ?array
    {
        $shim = $this->runtime()['s'][$name] ?? null;

        if (! is_string($shim) || $shim === '') {
            return null;
        }

        $parsed = Names::parse($shim);

        if ($parsed['name'] === '') {
            return null;
        }

        return [
            'family' => $parsed['family'] ?? 'classic',
            'style' => $parsed['style'] ?? 'solid',
            'name' => $parsed['name'],
        ];
    }

    public function definition(string $name): ?IconDefinition
    {
        $stored = $this->full()['icons'][$name] ?? null;

        if (is_array($stored)) {
            return IconDefinition::fromStorage($name, $stored);
        }

        // The full catalogue may not be present — a runtime-only deployment, or a console command
        // running before a build. The runtime index still knows the icon exists.
        $styles = $this->stylesFor($name);

        return $styles ? new IconDefinition(name: $name, styles: $styles) : null;
    }

    /**
     * Search, ranked the way a picker needs it: exact name first, then prefix, then substring,
     * then the metadata's own search terms.
     *
     * @param  array<string, mixed>  $filters
     * @return array{icons: IconDefinition[], total: int}
     */
    public function search(string $query = '', array $filters = [], int $limit = 120, int $offset = 0): array
    {
        $icons = $this->full()['icons'] ?? [];
        $query = strtolower(trim($query));
        $style = $filters['style'] ?? null;
        $category = $filters['category'] ?? null;
        $matches = [];

        foreach ($icons as $name => $stored) {
            $definition = IconDefinition::fromStorage((string) $name, (array) $stored);

            if ($style && ! $definition->hasStyle($style)) {
                continue;
            }

            if ($category && ! in_array($category, $definition->categories, true)) {
                continue;
            }

            if ($query === '') {
                $matches[] = [0, $definition];

                continue;
            }

            $score = $this->score($definition, $query);

            if ($score !== null) {
                $matches[] = [$score, $definition];
            }
        }

        if ($query !== '') {
            usort($matches, static function ($a, $b) {
                return $a[0] <=> $b[0] ?: strcmp($a[1]->name, $b[1]->name);
            });
        }

        $total = count($matches);
        $page = array_slice($matches, $offset, $limit);

        return [
            'icons' => array_map(static fn ($match) => $match[1], $page),
            'total' => $total,
        ];
    }

    /** Lower is better; null means no match at all. */
    private function score(IconDefinition $definition, string $query): ?int
    {
        $name = $definition->name;

        if ($name === $query) {
            return 0;
        }

        if (in_array($query, $definition->aliases, true)) {
            return 1;
        }

        if (str_starts_with($name, $query)) {
            return 2;
        }

        if (str_contains($name, $query)) {
            return 3;
        }

        $label = strtolower($definition->getLabel());

        if (str_contains($label, $query)) {
            return 4;
        }

        foreach ($definition->terms as $term) {
            $term = strtolower((string) $term);

            if ($term === $query) {
                return 5;
            }

            if (str_contains($term, $query)) {
                return 6;
            }
        }

        foreach ($definition->categories as $category) {
            if (str_contains(strtolower((string) $category), $query)) {
                return 7;
            }
        }

        return null;
    }

    /** @return string[] Every category in the catalogue, sorted. */
    public function categories(): array
    {
        $categories = [];

        foreach ($this->full()['icons'] ?? [] as $stored) {
            foreach ((array) ($stored['c'] ?? []) as $category) {
                $categories[$category] = true;
            }
        }

        $names = array_keys($categories);
        sort($names);

        return $names;
    }

    /** @return string[] Every style present in this catalogue. */
    public function styles(): array
    {
        $styles = [];

        foreach ($this->runtime()['i'] ?? [] as $letters) {
            foreach (str_split((string) $letters) as $letter) {
                $styles[$letter] = true;
            }
        }

        $flipped = array_flip(self::STYLE_LETTERS);
        $present = [];

        foreach (array_keys($styles) as $letter) {
            if (isset($flipped[$letter])) {
                $present[] = $flipped[$letter];
            }
        }

        // Font Awesome's own order, which is the order everyone expects to see them in.
        $order = array_keys(self::STYLE_LETTERS);
        usort($present, static fn ($a, $b) => array_search($a, $order, true) <=> array_search($b, $order, true));

        return $present;
    }

    /**
     * What the last build of this request actually downloaded.
     *
     * This is how `6` becomes `6.7.2` everywhere the CP shows a version — and why the catalogue
     * key is computed from the *requested* version: resolving reads the catalogue, so a key that
     * needed the resolved version could never be computed in the first place.
     */
    public function getResolvedVersion(string $requested): ?string
    {
        $version = $this->runtime($this->keyForRequest($requested))['v'] ?? null;

        return is_string($version) && $version !== '' ? $version : null;
    }

    /** @return array<string, mixed> What the CP shows about the current catalogue. */
    public function info(?string $key = null): array
    {
        $key ??= Plugin::getInstance()->sources->getSource()->getKey();
        $runtime = $this->runtime($key);
        $full = $this->full($key);
        $file = $this->localFile('runtime', $key);

        return [
            'built' => $file !== null,
            'key' => $key,
            'version' => $runtime['v'] ?? '',
            'builtAt' => $file !== null ? filemtime($file) : null,
            'icons' => count($runtime['i'] ?? []),
            'aliases' => count($runtime['a'] ?? []),
            'shims' => count($runtime['s'] ?? []),
            'searchable' => count($full['icons'] ?? []),
            'hasPaths' => (bool) ($runtime['paths'] ?? false),
            'hasStyleData' => (bool) ($runtime['sd'] ?? false),
            'from' => $full['from'] ?? '',
            'source' => $full['source'] ?? '',
        ];
    }

    // Building
    // -------------------------------------------------------------------------

    /**
     * Download (or read) the source's metadata and write the three artifacts.
     *
     * @return array<string, mixed> A summary, for the CP and the console to report.
     */
    public function build(?Source $source = null, bool $force = false): array
    {
        $source ??= Plugin::getInstance()->sources->getSource();
        $key = $source->getKey();

        if (! $force && $this->getIsBuilt($key)) {
            return ['skipped' => true] + $this->info($key);
        }

        $parsed = null;
        $from = '';
        $fromMetadata = false;
        $errors = [];

        foreach ($source->metadataUrls as $url) {
            try {
                $parsed = $this->parseMetadata($this->fetcher()->get($url), $url);
                $from = $url;
                $fromMetadata = true;
                break;
            } catch (\Throwable $e) {
                $errors[] = basename($url).': '.$e->getMessage();
            }
        }

        if ($parsed === null) {
            foreach ($source->cssParseUrls as $url) {
                try {
                    $parsed = $this->parseCss($this->fetcher()->get($url), $url, $source);
                    $from = $url;
                    break;
                } catch (\Throwable $e) {
                    $errors[] = basename($url).': '.$e->getMessage();
                }
            }
        }

        if ($parsed === null) {
            throw new RuntimeException('No icon data could be read. Tried: '.implode('; ', $errors ?: ['nothing — the source has no metadata or stylesheet URL']));
        }

        if ($fromMetadata) {
            $this->applyCategories($source, $parsed['icons'], $from);
        }

        // The URL says `@6` when the request was a range, so ask the registry what that resolved
        // to. Failing that, the range itself is the most honest answer available.
        $version = $this->versionFrom($from)
            ?: (Plugin::getInstance()->sources->newestMatching($source->requestedVersion) ?: $source->version);
        $shims = $this->fetchShims($source, $parsed['icons']);

        $runtime = [
            'v' => $version,
            'built' => time(),
            'paths' => $parsed['paths'] !== [],
            // Whether the style lists are real or inferred. A stylesheet cannot say which styles
            // an icon exists in, so a CSS-built catalogue must not be used to tell an author
            // their icon is unavailable in the style they asked for.
            'sd' => $fromMetadata,
            'i' => [],
            'a' => $parsed['aliases'],
            's' => $shims,
        ];

        $catalog = [
            'version' => $version,
            'built' => time(),
            'source' => $source->label,
            'from' => $from,
            'icons' => [],
        ];

        /** @var IconDefinition $definition */
        foreach ($parsed['icons'] as $name => $definition) {
            $letters = '';

            foreach ($definition->styles as $style) {
                $letters .= self::STYLE_LETTERS[$style] ?? '';
            }

            $runtime['i'][$name] = $letters !== '' ? $letters : 's';
            $catalog['icons'][$name] = $definition->forStorage();
        }

        $this->write('runtime', $key, $runtime);
        $this->write('catalog', $key, $catalog);

        if ($parsed['paths']) {
            $this->write('paths', $key, $parsed['paths']);
        }

        // The subset is per-catalogue, so a rebuild of the same key starts it over rather than
        // serving path data from a version that is no longer installed.
        @unlink($this->filePath('subset', $key));

        $this->forget();
        $summary = ['skipped' => false] + $this->info($key);

        if (Event::hasListeners(CatalogBuilt::class)) {
            Event::dispatch(new CatalogBuilt($source, $summary));
        }

        return $summary;
    }

    /**
     * Build the catalogue if nothing — neither this server nor the database — has one.
     *
     * For the picker, so an author is never told to go and find an admin: the first CP request
     * that needs the catalogue builds it once, under a mutex so a room full of open pickers does
     * not download it ten times. A failure is remembered for a few minutes rather than retried on
     * every keystroke.
     */
    public function ensureBuilt(): bool
    {
        if ($this->getIsBuilt()) {
            return true;
        }

        $source = Plugin::getInstance()->sources->getSource();
        $lock = 'awesemo:build:'.$source->getKey();

        if (Cache::get($lock.':failed')) {
            return false;
        }

        $mutex = Cache::lock($lock, 120);

        try {
            $acquired = $mutex->block(30);
        } catch (LockTimeoutException) {
            $acquired = false;
        }

        if (! $acquired) {
            $this->forget();

            return $this->getIsBuilt();
        }

        try {
            // Someone else may have finished while this request waited.
            $this->forget();

            if (! $this->getIsBuilt()) {
                $this->build($source);
            }

            return true;
        } catch (\Throwable $e) {
            Log::error(Plugin::LOG_PREFIX.'Automatic catalogue build failed: '.$e->getMessage());
            Cache::put($lock.':failed', true, 300);

            return false;
        } finally {
            $mutex->release();
        }
    }

    public function clear(?string $key = null): void
    {
        foreach (['runtime', 'catalog', 'paths'] as $kind) {
            $this->artifacts()->delete($this->fileName($kind, $key));
        }

        // The subset is a per-server shortcut into the path data, never persisted.
        @unlink($this->filePath('subset', $key));

        $this->forget();
    }

    /**
     * Every catalogue on disk, so the CP can show what a version switch would fall back on.
     *
     * @return array<string, mixed>
     */
    public function builtKeys(): array
    {
        $keys = [];

        foreach ($this->artifacts()->names('runtime-') as $name) {
            if (preg_match('/^runtime-([0-9a-f]+)\.json$/', $name, $match)) {
                $keys[$match[1]] = $this->info($match[1]);
            }
        }

        return $keys;
    }

    // Parsing
    // -------------------------------------------------------------------------

    /**
     * `icons.json` and `icon-families.json` in one parser.
     *
     * They differ in exactly two places — where the styles live and where the SVGs live — so a
     * second parser would be two ways to get the same thing subtly wrong.
     *
     * @return array{icons: array<string, IconDefinition>, paths: array<string, list<mixed>>, aliases: array<string, string>}
     */
    public function parseMetadata(string $json, string $label = ''): array
    {
        $data = Json::decodeIfJson($json);

        if (! is_array($data) || $data === []) {
            throw new RuntimeException('Not icon metadata.');
        }

        $icons = [];
        $paths = [];
        $aliases = [];

        foreach ($data as $name => $entry) {
            if (! is_string($name) || ! is_array($entry)) {
                continue;
            }

            $name = Names::normalizeName($name);

            if ($name === '') {
                continue;
            }

            $styles = [];
            $families = [];

            // icon-families.json: styles are grouped by licence, and free is what a free source
            // can actually render. Pro entries are kept out of the catalogue rather than shown
            // and then rendering as a blank square.
            if (isset($entry['familyStylesByLicense']) && is_array($entry['familyStylesByLicense'])) {
                $licensed = $entry['familyStylesByLicense']['free'] ?? [];

                foreach ((array) $licensed as $familyStyle) {
                    $family = (string) ($familyStyle['family'] ?? 'classic');
                    $style = (string) ($familyStyle['style'] ?? '');

                    if ($style !== '') {
                        $styles[$style] = true;
                        $families[$family] = true;
                    }
                }
            }

            if (! $styles) {
                foreach ((array) ($entry['free'] ?? $entry['styles'] ?? []) as $style) {
                    if (is_string($style) && $style !== '') {
                        $styles[$style] = true;
                    }
                }
            }

            if (! $styles) {
                continue;
            }

            $definition = new IconDefinition(
                name: $name,
                label: (string) ($entry['label'] ?? ''),
                styles: array_keys($styles),
                families: $families ? array_keys($families) : ['classic'],
                unicode: (string) ($entry['unicode'] ?? ''),
                terms: array_values(array_filter(array_map(
                    static fn ($term) => is_scalar($term) ? (string) $term : null,
                    (array) ($entry['search']['terms'] ?? []),
                ))),
                categories: array_values(array_filter(array_map(
                    static fn ($category) => is_string($category) ? $category : null,
                    (array) ($entry['categories'] ?? []),
                ))),
                aliases: array_values(array_filter(array_map(
                    static fn ($alias) => is_string($alias) ? Names::normalizeName($alias) : null,
                    (array) ($entry['aliases']['names'] ?? []),
                ))),
            );

            foreach ($definition->aliases as $alias) {
                if ($alias !== '' && $alias !== $name) {
                    $aliases[$alias] = $name;
                }
            }

            $icons[$name] = $definition;

            // SVGs: `svgs[family][style]` in icon-families, `svg[style]` in icons.json.
            $svgs = $entry['svgs'] ?? null;

            if (is_array($svgs)) {
                foreach ($svgs as $family => $byStyle) {
                    foreach ((array) $byStyle as $style => $svg) {
                        $this->collectPath($paths, $name, (string) $family, (string) $style, (array) $svg, $styles);
                    }
                }
            } elseif (is_array($entry['svg'] ?? null)) {
                foreach ($entry['svg'] as $style => $svg) {
                    $this->collectPath($paths, $name, 'classic', (string) $style, (array) $svg, $styles);
                }
            }
        }

        if (! $icons) {
            throw new RuntimeException('Metadata parsed but held no icons.');
        }

        return ['icons' => $icons, 'paths' => $paths, 'aliases' => $aliases];
    }

    /**
     * @param  array<string, mixed>  $paths
     * @param  array<string, mixed>  $svg
     * @param  array<string, bool>  $freeStyles
     */
    private function collectPath(array &$paths, string $name, string $family, string $style, array $svg, array $freeStyles): void
    {
        if (! isset($freeStyles[$style])) {
            return;
        }

        $path = $svg['path'] ?? null;

        if (! is_string($path) && ! is_array($path)) {
            return;
        }

        $width = (int) ($svg['width'] ?? 512);
        $height = (int) ($svg['height'] ?? 512);
        $key = ($family === 'classic' || $family === 'brands' ? $style : $family.'-'.$style).':'.$name;

        $paths[$key] = [$width, $height, $path];
    }

    /**
     * The fallback: names and code points scraped out of a stylesheet.
     *
     * This is what makes a kit or a hand-installed package searchable at all. It cannot know
     * which styles an icon exists in — a stylesheet does not say — so everything is claimed as
     * solid, and brands are recovered by parsing the brands stylesheet beside it. Claiming less
     * than the truth is the right way round: a missing style shows as unavailable, whereas a
     * style claimed and absent renders as a blank square on a live page.
     *
     * @return array{icons: array<string, IconDefinition>, paths: array<string, list<mixed>>, aliases: array<string, string>}
     */
    public function parseCss(string $css, string $label = '', ?Source $source = null): array
    {
        $icons = [];

        // `.fa-user::before, .fa-user:before { content: "\f007" }` — and the multi-selector form
        // Font Awesome uses for aliases, where several names share one declaration.
        if (! preg_match_all('/((?:\.fa-[a-z0-9-]+(?:::?before)?\s*,?\s*)+)\{\s*content\s*:\s*(?:var\([^)]*,\s*)?["\']\\\\([0-9a-f]{4,6})["\']/i', $css, $matches, PREG_SET_ORDER)) {
            throw new RuntimeException('No icon rules in that stylesheet.');
        }

        foreach ($matches as $match) {
            $unicode = strtolower($match[2]);

            if (! preg_match_all('/\.fa-([a-z0-9-]+?)(?=::?before|\s|,|$)/i', $match[1], $names)) {
                continue;
            }

            foreach ($names[1] as $name) {
                $name = Names::normalizeName($name);

                if ($name === '' || isset($icons[$name])) {
                    continue;
                }

                $icons[$name] = new IconDefinition(name: $name, styles: ['solid'], unicode: $unicode);
            }
        }

        if (! $icons) {
            throw new RuntimeException('No icon names in that stylesheet.');
        }

        // Brands live in their own file, and knowing which icons are brands is the difference
        // between `fa-brands fa-github` and a blank square.
        $brandsUrl = preg_replace('~/(all|fontawesome|font-awesome)(\.min)?\.css$~', '/brands$2.css', $label);

        if (is_string($brandsUrl) && $brandsUrl !== $label) {
            try {
                $brandsCss = $this->fetcher()->get($brandsUrl);

                if (preg_match_all('/\.fa-([a-z0-9-]+?)::?before/i', $brandsCss, $brandNames)) {
                    foreach ($brandNames[1] as $name) {
                        $name = Names::normalizeName($name);

                        if (isset($icons[$name])) {
                            $icons[$name]->styles = ['brands'];
                            $icons[$name]->families = ['brands'];
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::info(Plugin::LOG_PREFIX.'No brands stylesheet beside '.$label.': '.$e->getMessage());
            }
        }

        return ['icons' => $icons, 'paths' => [], 'aliases' => []];
    }

    /**
     * The v4 shim table: old name → the style and name it became.
     *
     * Without it, a site that upgraded from v4 markup gets a page of blank squares and no
     * explanation. With it, `fa fa-thumbs-o-up` renders as `fa-regular fa-thumbs-up`.
     *
     * The data is read from `css/v4-shims.css`, because that is where Font Awesome actually
     * publishes it — the npm package has no `shims.json`, whatever the docs imply, and the
     * stylesheet has been in every 5.x and 6.x release. Its rules carry an old name, a font
     * weight and a code point, and the code point is what identifies the modern icon:
     *
     *     .fa.fa-thumbs-o-up { font-family: 'Font Awesome 6 Free'; font-weight: 400 }
     *     .fa.fa-thumbs-o-up { --fa: "\f164" }
     *
     * @param  array<string, IconDefinition>  $icons
     * @return array<string, string>
     */
    private function fetchShims(Source $source, array $icons): array
    {
        $shims = [];
        $byUnicode = [];

        foreach ($icons as $name => $definition) {
            if ($definition->unicode !== '' && ! isset($byUnicode[$definition->unicode])) {
                $byUnicode[$definition->unicode] = $name;
            }
        }

        foreach ($this->shimUrls($source) as $url) {
            try {
                $css = $this->fetcher()->get($url);
            } catch (\Throwable) {
                continue;
            }

            if (! preg_match_all('/\.fa\.fa-([a-z0-9-]+)\s*\{([^}]*)\}/i', $css, $matches, PREG_SET_ORDER)) {
                continue;
            }

            $collected = [];

            foreach ($matches as $match) {
                $old = Names::normalizeName($match[1]);
                $body = $match[2];

                if ($old === '') {
                    continue;
                }

                $collected[$old] ??= ['style' => null, 'unicode' => null];

                if (preg_match('/--fa\s*:\s*["\']\\\\?([0-9a-f]{4,6})/i', $body, $unicode)) {
                    $collected[$old]['unicode'] = strtolower($unicode[1]);
                }

                if (stripos($body, 'Brands') !== false) {
                    $collected[$old]['style'] = 'brands';
                } elseif (preg_match('/font-weight\s*:\s*(\d+)/i', $body, $weight)) {
                    $collected[$old]['style'] = (int) $weight[1] <= 400 ? 'regular' : 'solid';
                }
            }

            foreach ($collected as $old => $shim) {
                // A name that is still a real icon needs no shim, and adding one would send it
                // somewhere else entirely.
                if (isset($icons[$old])) {
                    continue;
                }

                $name = $shim['unicode'] !== null ? ($byUnicode[$shim['unicode']] ?? null) : null;

                if ($name === null) {
                    continue;
                }

                $style = $shim['style'] ?? 'solid';
                $definition = $icons[$name] ?? null;

                // The shim's own weight is a claim about the *Pro* set as often as not; if this
                // catalogue does not have that style, use one it does rather than shim an icon
                // into a blank square.
                if ($definition && ! $definition->hasStyle($style)) {
                    $style = $definition->preferredStyle($style);
                }

                $shims[$old] = $style.':'.$name;
            }

            if ($shims) {
                break;
            }
        }

        // The `-o` suffix is v4's other way of saying "regular", and it covers renames the shim
        // stylesheet does not — including the ones a site invented for itself.
        foreach ($icons as $name => $definition) {
            if (! $definition->hasStyle('regular')) {
                continue;
            }

            $legacy = $name.'-o';

            if (! isset($shims[$legacy]) && ! isset($icons[$legacy])) {
                $shims[$legacy] = 'regular:'.$name;
            }
        }

        return $shims;
    }

    /**
     * Categories, from the one place Font Awesome publishes them.
     *
     * They are in `metadata/categories.yml` and nowhere else — not in `icons.json`, not in
     * `icon-families.json` — which is why an icon browser that reads only the icon metadata can
     * search but not browse. Failing to fetch or parse it costs the category filter and nothing
     * else, so it never fails a build.
     *
     * @param  array<string, IconDefinition>  $icons
     */
    private function applyCategories(Source $source, array $icons, string $from): void
    {
        $url = preg_replace('~/(icon-families|icons)\.json$~', '/categories.yml', $from);

        if (! is_string($url) || $url === $from || ! class_exists(Yaml::class)) {
            return;
        }

        try {
            $data = Yaml::parse($this->fetcher()->get($url));
        } catch (\Throwable $e) {
            Log::info(Plugin::LOG_PREFIX.'No icon categories beside '.$from.': '.$e->getMessage());

            return;
        }

        if (! is_array($data)) {
            return;
        }

        foreach ($data as $key => $category) {
            $label = is_array($category) ? (string) ($category['label'] ?? $key) : (string) $key;

            foreach ((array) ($category['icons'] ?? []) as $name) {
                $name = Names::normalizeName((string) $name);

                if (isset($icons[$name])) {
                    $icons[$name]->categories[] = $label;
                }
            }
        }
    }

    /** @return string[] Where a v4 shim stylesheet might be, best first. */
    private function shimUrls(Source $source): array
    {
        $urls = [];

        foreach ($source->cssParseUrls as $url) {
            $candidate = preg_replace('~/(all|fontawesome|font-awesome)(\.min)?\.css$~', '/v4-shims$2.css', $url);

            if (is_string($candidate) && $candidate !== $url) {
                $urls[] = $candidate;
            }
        }

        foreach ($source->metadataUrls as $url) {
            $candidate = preg_replace('~/metadata/(icon-families|icons)\.json$~', '/css/v4-shims.css', $url);

            if (is_string($candidate) && $candidate !== $url) {
                $urls[] = $candidate;
            }
        }

        return array_values(array_unique($urls));
    }

    // -------------------------------------------------------------------------

    private function versionFrom(string $url): ?string
    {
        return preg_match('/@(\d+\.\d+\.\d+)/', $url, $match) ? $match[1] : null;
    }

    /** The key a given version request maps to, without building a Source — see above. */
    private function keyForRequest(string $requested): string
    {
        $settings = Plugin::getInstance()->getSettings();

        $identity = match ($settings->source) {
            Settings::SOURCE_KIT => $settings->getResolvedKitCode(),
            Settings::SOURCE_LOCAL => $settings->getResolvedLocalPath(),
            default => $settings->cdnProvider,
        };

        return Source::keyFor($settings->source, $requested, $identity);
    }

    /** @param array<string, mixed> $data */
    private function write(string $kind, string $key, array $data): void
    {
        $this->artifacts()->put($this->fileName($kind, $key), Json::encode($data));
    }

    private function artifacts(): Artifacts
    {
        return Plugin::getInstance()->artifacts;
    }

    private function fetcher(): Fetcher
    {
        return Plugin::getInstance()->fetcher;
    }
}
