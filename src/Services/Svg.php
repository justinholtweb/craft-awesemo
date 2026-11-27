<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Services;

use CraftCms\Cms\Support\Html;
use CraftCms\Cms\Support\Json;
use CraftCms\Cms\Support\Url;
use Illuminate\Support\Facades\Log;
use JustinHoltWeb\Awesemo\Models\Icon;
use JustinHoltWeb\Awesemo\Plugin;

/**
 * Path data, and the two things you can do with it: inline it, or put it in a sprite.
 *
 * The interesting part is the subset. Full path data for the free set is megabytes, which is
 * fine to keep on disk and not fine to read on a page view — so the first time an icon renders as
 * SVG its path is copied into `subset-<key>.json`, and from then on that small file answers every
 * request. A site rendering twelve icons reads twelve icons' worth of JSON, not two thousand.
 */
class Svg
{
    /** @var array<string, mixed> array{0: int, 1: int, 2: string|list<string>}|false> */
    private array $memo = [];

    /** @var array<string, mixed> array>|null */
    private ?array $subset = null;

    private bool $subsetDirty = false;

    /** @var array<string, true> Keys rendered this request, so the sprite knows what to hold. */
    private array $used = [];

    /**
     * The markup that goes inside an `<svg>` for this icon, plus the box it is drawn in.
     *
     * @return array{width: int, height: int, inner: string}|null
     */
    public function symbolFor(Icon $icon): ?array
    {
        if ($icon->getIsCustom()) {
            $custom = Plugin::getInstance()->customIcons->find($icon->name);

            if ($custom === null) {
                return null;
            }

            $this->used[$icon->getKey()] = true;

            return ['width' => $custom->width, 'height' => $custom->height, 'inner' => $custom->body];
        }

        $path = $this->pathFor($icon);

        if ($path === null) {
            return null;
        }

        [$width, $height, $d] = $path;
        $this->used[$icon->getKey()] = true;

        // Duotone ships two paths: the secondary layer is the faint one, and the classes are the
        // ones Font Awesome's own stylesheet targets, so `fa-swap-opacity` keeps working.
        if (is_array($d)) {
            $secondary = (string) ($d[0] ?? '');
            $primary = (string) ($d[1] ?? '');

            return [
                'width' => $width,
                'height' => $height,
                'inner' => '<path class="fa-secondary" fill="currentColor" d="'.Html::encode($secondary).'"/>'
                    .'<path class="fa-primary" fill="currentColor" d="'.Html::encode($primary).'"/>',
            ];
        }

        return [
            'width' => $width,
            'height' => $height,
            'inner' => '<path fill="currentColor" d="'.Html::encode((string) $d).'"/>',
        ];
    }

    /** @return array{0: int, 1: int, 2: string|list<string>}|null */
    public function pathFor(Icon $icon): ?array
    {
        $key = $icon->getKey();

        if (array_key_exists($key, $this->memo)) {
            return $this->memo[$key] ?: null;
        }

        $subset = $this->loadSubset();

        if (isset($subset[$key]) && is_array($subset[$key])) {
            return $this->memo[$key] = $subset[$key];
        }

        $path = $this->fromFullPaths($key);

        if ($path === null) {
            $this->memo[$key] = false;

            return null;
        }

        $this->subset[$key] = $path;
        $this->subsetDirty = true;
        $this->saveSubset();

        return $this->memo[$key] = $path;
    }

    public function getHasPathData(): bool
    {
        return Plugin::getInstance()->catalog->localFile('paths') !== null;
    }

    /** @return string[] Keys rendered so far this request. */
    public function getUsedKeys(): array
    {
        return array_keys($this->used);
    }

    // The sprite
    // -------------------------------------------------------------------------

    public function spriteName(?string $key = null): string
    {
        $key ??= Plugin::getInstance()->sources->getSource()->getKey();

        return 'sprite-'.$key.'.svg';
    }

    public function spritePath(?string $key = null): string
    {
        return Plugin::getInstance()->artifacts->path($this->spriteName($key));
    }

    /** The built sprite on this server — restored from the database if need be — or null. */
    public function spriteFile(): ?string
    {
        return Plugin::getInstance()->artifacts->local($this->spriteName());
    }

    public function getSpriteUrl(): string
    {
        $file = $this->spriteFile();
        $url = Url::siteUrl('awesemo/sprite.svg');

        // The sprite is served from a fixed path, so the only thing that can tell a browser it
        // changed is the query string. A restored file carries its row's time, so every server
        // hands out the same one.
        return $file !== null ? Url::urlWithParams($url, ['v' => filemtime($file)]) : $url;
    }

    public function spriteId(string $iconKey): string
    {
        return str_replace(':', '-', $iconKey);
    }

    /**
     * Build a sprite holding exactly the icons named — or, given nothing, everything this site is
     * known to use.
     *
     * @param  string[]|null  $keys
     * @return array{icons: int, missing: string[], bytes: int, path: string}
     */
    public function buildSprite(?array $keys = null): array
    {
        $keys ??= $this->knownKeys();
        $symbols = [];
        $missing = [];

        foreach (array_unique($keys) as $key) {
            $icon = Icon::fromValue($key);

            if ($icon === null) {
                $missing[] = $key;

                continue;
            }

            $symbol = $this->symbolFor($icon);

            if ($symbol === null) {
                $missing[] = $key;

                continue;
            }

            $symbols[] = sprintf(
                '<symbol id="%s" viewBox="0 0 %d %d">%s</symbol>',
                Html::encode($this->spriteId($icon->getKey())),
                $symbol['width'],
                $symbol['height'],
                $symbol['inner'],
            );
        }

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" style="display:none" aria-hidden="true">'
            .implode('', $symbols)
            .'</svg>';

        $path = $this->spritePath();
        Plugin::getInstance()->artifacts->put($this->spriteName(), $svg);

        return [
            'icons' => count($symbols),
            'missing' => $missing,
            'bytes' => strlen($svg),
            'path' => $path,
        ];
    }

    public function readSprite(): ?string
    {
        return Plugin::getInstance()->artifacts->get($this->spriteName());
    }

    /**
     * Every icon key this site is known to want: what the usage scan found, plus whatever the
     * subset has already collected, plus every custom icon.
     *
     * @return string[]
     */
    public function knownKeys(): array
    {
        $keys = array_keys($this->loadSubset());

        foreach (Plugin::getInstance()->usage->cachedKeys() as $key) {
            $keys[] = $key;
        }

        foreach (Plugin::getInstance()->customIcons->all() as $custom) {
            $keys[] = 'custom:'.$custom->name;
        }

        return array_values(array_unique($keys));
    }

    // The subset
    // -------------------------------------------------------------------------

    public function forgetSubset(): void
    {
        $this->memo = [];
        $this->subset = null;
        $this->subsetDirty = false;
    }

    public function subsetSize(): int
    {
        return count($this->loadSubset());
    }

    /** @return array<string, mixed> */
    private function loadSubset(): array
    {
        if ($this->subset !== null) {
            return $this->subset;
        }

        $file = Plugin::getInstance()->catalog->filePath('subset');

        if (! is_file($file)) {
            return $this->subset = [];
        }

        $decoded = Json::decodeIfJson((string) file_get_contents($file));

        return $this->subset = is_array($decoded) ? $decoded : [];
    }

    /**
     * Written under a lock, and re-read inside it.
     *
     * Two requests rendering two different new icons at the same time would otherwise each write
     * their own idea of the subset and one would lose — not fatal, but it would mean the big
     * file gets read again on the next hit, forever.
     */
    private function saveSubset(): void
    {
        if (! $this->subsetDirty) {
            return;
        }

        $file = Plugin::getInstance()->catalog->filePath('subset');
        $handle = @fopen($file, 'c+');

        if ($handle === false) {
            return;
        }

        try {
            if (! flock($handle, LOCK_EX)) {
                return;
            }

            $existing = stream_get_contents($handle);
            $decoded = $existing ? Json::decodeIfJson($existing) : [];
            $merged = (is_array($decoded) ? $decoded : []) + $this->subset;

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, Json::encode($merged));
            fflush($handle);

            $this->subset = $merged;
            $this->subsetDirty = false;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * The expensive read, and the one this whole class exists to avoid doing twice.
     *
     * @return array{0: int, 1: int, 2: string|list<string>}|null
     */
    private function fromFullPaths(string $key): ?array
    {
        static $paths = null;

        if ($paths === null) {
            $file = Plugin::getInstance()->catalog->localFile('paths');

            if ($file === null) {
                Log::info(Plugin::LOG_PREFIX.'SVG mode needs path data, and this catalogue has none. Rebuild it from a source with metadata.');

                return null;
            }

            $decoded = Json::decodeIfJson((string) file_get_contents($file));
            $paths = is_array($decoded) ? $decoded : [];
        }

        $entry = $paths[$key] ?? null;

        if (! is_array($entry) || count($entry) < 3) {
            return null;
        }

        return [(int) $entry[0], (int) $entry[1], $entry[2]];
    }
}
