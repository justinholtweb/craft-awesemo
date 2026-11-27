<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Services;

use CraftCms\Cms\Support\Json;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use JustinHoltWeb\Awesemo\Models\Settings;
use JustinHoltWeb\Awesemo\Models\Source;
use JustinHoltWeb\Awesemo\Plugin;

use function CraftCms\Cms\t;

/**
 * Settings in, one {@see Source} out.
 *
 * The whole point of the plugin in one service: a site has *one* Font Awesome, chosen in one
 * place, and everything else asks here rather than building its own URL.
 */
class Sources
{
    public const FREE_PACKAGE = '@fortawesome/fontawesome-free';

    public const V4_PACKAGE = 'font-awesome';

    /** The version served when settings say nothing useful. Deliberately a range, not a pin. */
    public const DEFAULT_VERSION = '6';

    private ?Source $source = null;

    /** @var array<string, string[]>|null */
    private ?array $availableVersions = null;

    public function getSource(bool $refresh = false): Source
    {
        if ($this->source === null || $refresh) {
            $this->source = $this->buildSource(Plugin::getInstance()->getSettings());
        }

        return $this->source;
    }

    /** Used by anything that changes settings mid-request — the settings screen preview, tests. */
    public function forSettings(Settings $settings): Source
    {
        return $this->buildSource($settings);
    }

    private function buildSource(Settings $settings): Source
    {
        return match ($settings->source) {
            Settings::SOURCE_KIT => $this->kitSource($settings),
            Settings::SOURCE_LOCAL => $this->localSource($settings),
            Settings::SOURCE_NONE => $this->noneSource($settings),
            default => $this->cdnSource($settings),
        };
    }

    // CDN
    // -------------------------------------------------------------------------

    private function cdnSource(Settings $settings): Source
    {
        $requested = $settings->version ?: self::DEFAULT_VERSION;
        $resolved = $this->resolveVersion($requested);
        $major = (int) (explode('.', $resolved)[0]);
        $exact = (bool) preg_match('/^\d+\.\d+\.\d+$/', $resolved);
        $notes = [];

        $provider = $settings->cdnProvider;

        // cdnjs has no idea what `6` means — its URLs carry an exact version and nothing else.
        // Rather than serve a 404 stylesheet, fall back and say so.
        if ($provider === 'cdnjs' && ! $exact) {
            $provider = 'jsdelivr';
            $notes[] = t('cdnjs needs an exact version, so jsDelivr is serving {version} until the catalogue resolves one.', ['version' => $resolved], category: 'awesemo');
        }

        $source = new Source(
            type: Settings::SOURCE_CDN,
            requestedVersion: $requested,
            version: $resolved,
            major: $major,
            label: t('Font Awesome {version} Free · {provider}', [
                'version' => $resolved,
                'provider' => $provider === 'cdnjs' ? 'cdnjs' : 'jsDelivr',
            ], category: 'awesemo'),
            versionIsExact: $exact,
            notes: $notes,
            identity: $settings->cdnProvider,
        );

        $files = $this->cssFileNames($settings, $major);

        if ($provider === 'cdnjs') {
            $base = 'https://cdnjs.cloudflare.com/ajax/libs/'.($major <= 4 ? 'font-awesome' : 'font-awesome').'/'.$resolved;
            $source->preconnect = 'https://cdnjs.cloudflare.com';
        } else {
            $package = $major <= 4 ? self::V4_PACKAGE : self::FREE_PACKAGE;
            $base = 'https://cdn.jsdelivr.net/npm/'.$package.'@'.$resolved;
            $source->preconnect = 'https://cdn.jsdelivr.net';
        }

        foreach ($files as $file) {
            $source->cssUrls[] = $base.'/css/'.$file.'.min.css';
        }

        if ($settings->loadV4Shim && $major >= 5) {
            $source->cssUrls[] = $base.'/css/v4-shims.min.css';
        }

        // Metadata only ever comes from jsDelivr: cdnjs publishes the distributable, not the
        // package, so `metadata/` is simply not there.
        $metaPackage = $major <= 4 ? self::V4_PACKAGE : self::FREE_PACKAGE;
        $metaBase = 'https://cdn.jsdelivr.net/npm/'.$metaPackage.'@'.$resolved;

        if ($major >= 5) {
            $source->metadataUrls = [
                $metaBase.'/metadata/icon-families.json',
                $metaBase.'/metadata/icons.json',
            ];
        }

        $source->cssParseUrls = [$metaBase.'/css/'.($major <= 4 ? 'font-awesome' : 'all').'.css'];
        $source->hasMetadata = $source->metadataUrls !== [];

        return $source;
    }

    // Kits
    // -------------------------------------------------------------------------

    /**
     * A kit is a script, not a stylesheet, and it decides its own version — so the version
     * setting is only a hint about which metadata to search against.
     */
    private function kitSource(Settings $settings): Source
    {
        $code = $settings->getResolvedKitCode();
        $version = $this->resolveVersion($settings->version ?: self::DEFAULT_VERSION);
        $major = (int) (explode('.', $version)[0]);

        $source = new Source(
            type: Settings::SOURCE_KIT,
            requestedVersion: $settings->version,
            version: $version,
            major: $major,
            label: $code
                ? t('Font Awesome kit {code}', ['code' => $code], category: 'awesemo')
                : t('Font Awesome kit (no code set)', category: 'awesemo'),
            versionIsExact: false,
            notes: [t('A kit chooses its own version and styles. The version below only decides which catalogue the picker searches.', category: 'awesemo')],
            identity: $code,
        );

        if ($code !== '') {
            $source->jsUrls[] = 'https://kit.fontawesome.com/'.$code.'.js';
            $source->preconnect = 'https://ka-p.fontawesome.com';
        }

        // A kit's own icon list is not public, so search runs against the free catalogue for the
        // matching major. Pro icons in a Pro kit still *render* — they are simply not searchable
        // here unless the site uploads the Pro metadata as a local source.
        $metaBase = 'https://cdn.jsdelivr.net/npm/'.self::FREE_PACKAGE.'@'.$version;
        $source->metadataUrls = [
            $metaBase.'/metadata/icon-families.json',
            $metaBase.'/metadata/icons.json',
        ];
        $source->cssParseUrls = [$metaBase.'/css/all.css'];
        $source->hasMetadata = true;

        return $source;
    }

    // Self-hosted
    // -------------------------------------------------------------------------

    private function localSource(Settings $settings): Source
    {
        $path = $settings->getResolvedLocalPath();
        $url = $settings->getResolvedLocalUrl();
        $version = $this->localVersion($path) ?? ($settings->version ?: self::DEFAULT_VERSION);
        $major = (int) (explode('.', $version)[0]);

        $source = new Source(
            type: Settings::SOURCE_LOCAL,
            requestedVersion: $settings->version,
            version: $version,
            major: $major,
            label: t('Self-hosted Font Awesome {version}', ['version' => $version], category: 'awesemo'),
            versionIsExact: (bool) preg_match('/^\d+\.\d+\.\d+$/', $version),
            identity: $path,
        );

        foreach ($this->cssFileNames($settings, $major) as $file) {
            $source->cssUrls[] = $url.'/css/'.$file.'.min.css';
        }

        if ($settings->loadV4Shim && $major >= 5) {
            $source->cssUrls[] = $url.'/css/v4-shims.min.css';
        }

        // Local metadata is read straight off disk — no network, and it is the only way a Pro
        // package's light, thin, duotone and sharp icons become searchable.
        foreach (['icon-families.json', 'icons.json'] as $file) {
            $candidate = $path.DIRECTORY_SEPARATOR.'metadata'.DIRECTORY_SEPARATOR.$file;

            if (is_file($candidate)) {
                $source->metadataUrls[] = $candidate;
            }
        }

        foreach (['all.css', 'fontawesome.css', 'font-awesome.css'] as $file) {
            $candidate = $path.DIRECTORY_SEPARATOR.'css'.DIRECTORY_SEPARATOR.$file;

            if (is_file($candidate)) {
                $source->cssParseUrls[] = $candidate;
            }
        }

        $source->hasMetadata = $source->metadataUrls !== [];

        if (! $source->hasMetadata) {
            $source->notes[] = t('No metadata/ directory found, so icons come from the stylesheet: search terms and SVG mode will be unavailable.', category: 'awesemo');
        }

        return $source;
    }

    private function noneSource(Settings $settings): Source
    {
        $version = $settings->version ?: self::DEFAULT_VERSION;
        $major = (int) (explode('.', $version)[0]);
        $metaBase = 'https://cdn.jsdelivr.net/npm/'.($major <= 4 ? self::V4_PACKAGE : self::FREE_PACKAGE).'@'.$version;

        return new Source(
            type: Settings::SOURCE_NONE,
            requestedVersion: $version,
            version: $version,
            major: $major,
            metadataUrls: $major >= 5 ? [$metaBase.'/metadata/icon-families.json', $metaBase.'/metadata/icons.json'] : [],
            cssParseUrls: [$metaBase.'/css/'.($major <= 4 ? 'font-awesome' : 'all').'.css'],
            label: t('Loaded by the site itself', category: 'awesemo'),
            hasMetadata: $major >= 5,
            notes: [t('Awesemo will not load any CSS. Icons still render, and the picker still works — the site is responsible for putting Font Awesome on the page.', category: 'awesemo')],
        );
    }

    // Versions
    // -------------------------------------------------------------------------

    /**
     * Turn `6`, `6.7` or `latest` into the most specific version we can honestly claim.
     *
     * A range is left alone when nothing better is known: jsDelivr resolves `@6` itself, so the
     * stylesheet is right even when we cannot name the patch. The catalogue records what it
     * actually downloaded, which is what makes the answer exact later.
     */
    public function resolveVersion(string $requested): string
    {
        $requested = trim($requested) ?: self::DEFAULT_VERSION;
        $known = Plugin::getInstance()->catalog->getResolvedVersion($requested);

        if ($known !== null) {
            return $known;
        }

        if ($requested === 'latest') {
            // `latest` is a real jsDelivr tag, so this is a working URL even before the catalogue
            // has ever been built.
            return 'latest';
        }

        return $requested;
    }

    /**
     * Every version the registry offers, newest first, grouped by major.
     *
     * @return array<int|string, list<string>> Keyed by major; PHP turns `"6"` into `6`.
     */
    public function availableVersions(bool $refresh = false): array
    {
        if ($this->availableVersions !== null && ! $refresh) {
            return $this->availableVersions;
        }

        $key = 'awesemo:versions';

        if (! $refresh) {
            $cached = Cache::get($key);

            if (is_array($cached)) {
                return $this->availableVersions = $cached;
            }
        }

        $versions = [];

        try {
            $body = Plugin::getInstance()->fetcher->get('https://data.jsdelivr.com/v1/packages/npm/'.self::FREE_PACKAGE);
            $data = Json::decodeIfJson($body);

            foreach ($data['versions'] ?? [] as $entry) {
                $version = is_array($entry) ? ($entry['version'] ?? null) : $entry;

                if (! is_string($version) || ! preg_match('/^(\d+)\.\d+\.\d+$/', $version, $match)) {
                    continue;
                }

                $versions[$match[1]][] = $version;
            }
        } catch (\Throwable $e) {
            Log::warning(Plugin::LOG_PREFIX.'Could not list Font Awesome versions: '.$e->getMessage());
        }

        foreach ($versions as $major => $list) {
            usort($list, static fn ($a, $b) => version_compare($b, $a));
            $versions[$major] = $list;
        }

        krsort($versions);

        if ($versions) {
            Cache::put($key, $versions, 86400);
        }

        return $this->availableVersions = $versions;
    }

    /**
     * The newest published release matching a request like `6`, `6.7` or `latest`.
     *
     * The CDN resolves ranges by itself, so this is not needed to *serve* the right files — it is
     * needed to be able to say which version that was, which is the question everyone actually
     * asks when an icon goes missing.
     */
    public function newestMatching(string $requested): ?string
    {
        $requested = trim($requested);
        $versions = $this->availableVersions();

        if (! $versions) {
            return null;
        }

        if ($requested === 'latest' || $requested === '') {
            $newest = null;

            foreach ($versions as $list) {
                foreach ($list as $version) {
                    if ($newest === null || version_compare($version, $newest, '>')) {
                        $newest = $version;
                    }
                }
            }

            return $newest;
        }

        if (preg_match('/^\d+\.\d+\.\d+$/', $requested)) {
            return $requested;
        }

        foreach ($versions as $list) {
            foreach ($list as $version) {
                // `6` matches 6.x.y, `6.7` matches 6.7.x — a prefix match, with the dot, so `6`
                // never matches `60.x`.
                if (str_starts_with($version.'.', $requested.'.')) {
                    return $version;
                }
            }
        }

        return null;
    }

    /** The newest release in the major this site is on, if it is newer than what is live. */
    public function newerVersion(): ?string
    {
        $source = $this->getSource();
        $versions = $this->availableVersions();
        $major = (string) $source->major;
        $newest = $versions[$major][0] ?? null;

        if ($newest === null || ! $source->versionIsExact) {
            return null;
        }

        return version_compare($newest, $source->version, '>') ? $newest : null;
    }

    /** The newest major published, when it is newer than the one this site is on. */
    public function newerMajor(): ?int
    {
        $majors = array_map('intval', array_keys($this->availableVersions()));

        if (! $majors) {
            return null;
        }

        $newest = max($majors);

        return $newest > $this->getSource()->major ? $newest : null;
    }

    /** @return string[] */
    private function cssFileNames(Settings $settings, int $major): array
    {
        if ($major <= 4) {
            return ['font-awesome'];
        }

        $files = $settings->cssFiles ?: ['all'];

        if (in_array('all', $files, true)) {
            return ['all'];
        }

        // The base stylesheet holds the sizing, animation and layout classes; loading `solid`
        // without it gets you glyphs with no `fa-2x`, no `fa-fw` and no spin.
        if (! in_array('fontawesome', $files, true)) {
            array_unshift($files, 'fontawesome');
        }

        return array_values(array_unique($files));
    }

    /** Read the version out of a self-hosted package rather than trusting the setting. */
    private function localVersion(string $path): ?string
    {
        foreach (['package.json', 'metadata/icons.json'] as $file) {
            $candidate = $path.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $file);

            if (! is_file($candidate)) {
                continue;
            }

            if (str_ends_with($file, 'package.json')) {
                $data = Json::decodeIfJson((string) file_get_contents($candidate));

                if (is_array($data) && isset($data['version']) && is_string($data['version'])) {
                    return $data['version'];
                }
            }
        }

        // Failing that, the stylesheet says so in its banner comment.
        foreach (['all.css', 'font-awesome.css', 'all.min.css'] as $file) {
            $candidate = $path.DIRECTORY_SEPARATOR.'css'.DIRECTORY_SEPARATOR.$file;

            if (is_file($candidate)) {
                $head = (string) file_get_contents($candidate, false, null, 0, 2048);

                if (preg_match('/Font Awesome[^\d]*(\d+\.\d+\.\d+)/i', $head, $match)) {
                    return $match[1];
                }
            }
        }

        return null;
    }
}
