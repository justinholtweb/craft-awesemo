<?php

namespace justinholtweb\awesemo\models;

use Craft;
use craft\base\Model;
use craft\helpers\App;

/**
 * Plugin settings.
 *
 * Nothing here is `required`. A required rule makes `savePluginSettings()` fail wholesale, so a
 * fresh install could not save *any* setting until that one field was filled in — values are
 * validated for correctness when present instead.
 */
class Settings extends Model
{
    public const SOURCE_CDN = 'cdn';
    public const SOURCE_KIT = 'kit';
    public const SOURCE_LOCAL = 'local';
    public const SOURCE_NONE = 'none';

    public const MODE_WEBFONT = 'webfont';
    public const MODE_SVG = 'svg';
    public const MODE_SPRITE = 'sprite';

    public const DELIVERY_AUTO = 'auto';
    public const DELIVERY_MANUAL = 'manual';
    public const DELIVERY_OFF = 'off';

    // Where Font Awesome comes from
    // -------------------------------------------------------------------------

    /** `cdn`, `kit`, `local`, or `none` when the site loads Font Awesome by itself. */
    public string $source = self::SOURCE_CDN;

    /**
     * The version to serve, as anything the CDN understands: `6`, `6.7`, `6.7.2`, `latest`.
     *
     * A range is the friendlier default — patch releases arrive without anyone doing anything,
     * and Font Awesome does not rename icons inside a major. The catalogue records the concrete
     * version it resolved to, so "which version is actually live" is always answerable.
     */
    public string $version = '6';

    /** `jsdelivr` or `cdnjs`. Both serve the free package; only jsDelivr serves the metadata. */
    public string $cdnProvider = 'jsdelivr';

    /** A Font Awesome kit code — the `abc123def4` in `https://kit.fontawesome.com/abc123def4.js`. */
    public string $kitCode = '';

    /**
     * Path to a self-hosted Font Awesome package: the directory holding `css/`, `webfonts/` and
     * (for SVG mode and full search) `metadata/`. Aliases are resolved, so `@webroot/fontawesome`
     * works.
     */
    public string $localPath = '@webroot/fontawesome';

    /** The public URL that path is served from. */
    public string $localUrl = '/fontawesome';

    // Delivery
    // -------------------------------------------------------------------------

    /**
     * `auto` registers the stylesheet (or kit script) on every site request, `manual` waits for
     * `{{ craft.awesemo.head() }}`, `off` never registers anything.
     */
    public string $delivery = self::DELIVERY_AUTO;

    /** Which CSS files to load: `all`, or a subset like `['fontawesome', 'solid', 'brands']`. */
    public array $cssFiles = ['all'];

    /** Add a `<link rel="preload">` for the stylesheet. */
    public bool $preload = false;

    /** Use Subresource Integrity hashes when the source publishes them. */
    public bool $sri = true;

    /**
     * Strip other copies of Font Awesome from the response.
     *
     * The reason this plugin exists in WordPress form: two versions of Font Awesome on one page
     * means whichever loads last wins the class names, and half the icons on the site go blank.
     * Only ever removes *other* copies, and only when Awesemo is delivering one itself.
     */
    public bool $dedupe = true;

    /** Also load Font Awesome's v4 shim stylesheet, for markup this plugin never sees. */
    public bool $loadV4Shim = false;

    // Rendering
    // -------------------------------------------------------------------------

    /** `webfont`, `svg` or `sprite` — the default for every render that does not say otherwise. */
    public string $mode = self::MODE_WEBFONT;

    /** The style assumed when an author writes a bare name like `user`. */
    public string $defaultStyle = 'solid';

    /** The family assumed when an author writes a bare name: `classic`, `sharp`, `duotone`. */
    public string $defaultFamily = 'classic';

    /** Resolve v4/v5 names through Font Awesome's shim table rather than rendering a blank box. */
    public bool $resolveLegacyNames = true;

    /** What to render when a name resolves to nothing at all. Empty renders nothing. */
    public string $fallbackIcon = '';

    /** Register a bare `icon()` Twig function as well as `awesemo()`. Off — it is a common name. */
    public bool $registerIconFunction = false;

    /** Serve the generated subset sprite from `/awesemo/sprite.svg`. */
    public bool $spriteRoute = true;

    // Catalogue
    // -------------------------------------------------------------------------

    /** How long a built catalogue is trusted before the health screen calls it stale, in seconds. */
    public int $catalogMaxAge = 2592000;

    /** Let editors upload their own SVGs and use them as icons. */
    public bool $allowCustomIcons = true;

    /** Log a warning when a template or a field asks for an icon the catalogue does not have. */
    public bool $warnOnUnknownIcons = true;

    // Control panel
    // -------------------------------------------------------------------------

    /** The CP sidebar label. Empty uses “Awesemo”. */
    public ?string $navLabel = null;

    /** The CP sidebar icon: a name from Craft's icon picker, e.g. `icons`. Empty uses Awesemo's own. */
    public ?string $navIcon = null;

    /**
     * Raw SVG for the CP sidebar icon. Wins over `navIcon`. Stored as entered and sanitised every
     * time it is drawn, so a sanitiser fix applies to markup saved before it.
     */
    public ?string $navIconSvg = null;

    /** The largest pasted SVG icon accepted, in bytes. */
    public const MAX_NAV_SVG_BYTES = 20000;

    public function defineRules(): array
    {
        return [
            // Blank means "use Awesemo's own", stored as null rather than an empty string.
            [['navLabel', 'navIcon', 'navIconSvg'], 'filter', 'filter' => static function($value) {
                $value = trim((string)$value);

                return $value === '' ? null : $value;
            }],
            [['navLabel'], 'string', 'max' => 64],
            [['navIcon'], 'validateNavIcon', 'skipOnEmpty' => true],
            [['navIconSvg'], 'string', 'max' => self::MAX_NAV_SVG_BYTES],
            [['navIconSvg'], 'validateNavIconSvg', 'skipOnEmpty' => true],
            [['source'], 'in', 'range' => [self::SOURCE_CDN, self::SOURCE_KIT, self::SOURCE_LOCAL, self::SOURCE_NONE]],
            [['mode'], 'in', 'range' => [self::MODE_WEBFONT, self::MODE_SVG, self::MODE_SPRITE]],
            [['delivery'], 'in', 'range' => [self::DELIVERY_AUTO, self::DELIVERY_MANUAL, self::DELIVERY_OFF]],
            [['cdnProvider'], 'in', 'range' => ['jsdelivr', 'cdnjs']],
            [['catalogMaxAge'], 'integer', 'min' => 0],
            [['version'], 'match', 'pattern' => '/^(latest|\d+(\.\d+){0,2})$/', 'message' => Craft::t('awesemo', 'Use a version like 6, 6.7 or 6.7.2 — or “latest”.')],
            [['kitCode'], 'match', 'pattern' => '/^[a-z0-9]+$/i', 'skipOnEmpty' => true, 'message' => Craft::t('awesemo', 'A kit code is the code on its own, not the whole script URL.')],
            [['cssFiles'], 'validateCssFiles', 'skipOnEmpty' => false],
            [['kitCode'], 'validateKit'],
            [['localPath', 'localUrl'], 'validateLocal'],
        ];
    }

    /**
     * Craft's editable tables and checkbox groups both post shapes that are not a list of
     * strings, so normalise here rather than in a setter — the property stays a plain array for
     * every reader.
     */
    public function validateCssFiles(): void
    {
        $files = [];

        foreach ((array)$this->cssFiles as $key => $value) {
            if (is_array($value)) {
                $value = $value['value'] ?? $value['file'] ?? null;
            } elseif (is_bool($value) || $value === '1') {
                // Checkbox group: the key is the value.
                $value = $value ? $key : null;
            }

            $value = is_string($value) ? trim($value) : null;

            if ($value !== null && $value !== '') {
                $files[] = $value;
            }
        }

        $this->cssFiles = $files ?: ['all'];
    }

    public function validateKit(): void
    {
        if ($this->source === self::SOURCE_KIT && $this->kitCode === '') {
            $this->addError('kitCode', Craft::t('awesemo', 'A kit needs its code before it can load.'));
        }
    }

    public function validateLocal(): void
    {
        if ($this->source !== self::SOURCE_LOCAL) {
            return;
        }

        $path = $this->getResolvedLocalPath();

        if ($path === '' || !is_dir($path)) {
            $this->addError('localPath', Craft::t('awesemo', 'No directory at {path}.', ['path' => $path ?: '—']));
        } elseif (!is_dir($path . DIRECTORY_SEPARATOR . 'css')) {
            $this->addError('localPath', Craft::t('awesemo', 'That directory has no css/ folder — point at the unzipped Font Awesome package itself.'));
        }

        if (trim($this->localUrl) === '') {
            $this->addError('localUrl', Craft::t('awesemo', 'Self-hosted files need the URL they are served from.'));
        }
    }

    public function validateNavIcon(string $attribute): void
    {
        if (!self::cpIconExists((string)$this->$attribute)) {
            $this->addError($attribute, Craft::t('awesemo', 'Choose an icon from the icon picker.'));
        }
    }

    public function validateNavIconSvg(string $attribute): void
    {
        if (!self::isSvgMarkup((string)$this->$attribute)) {
            $this->addError($attribute, Craft::t('awesemo', 'Paste a single <svg> element.'));
        }
    }

    /**
     * Whether a name is one of the icons Craft's own icon picker offers. Not the Font Awesome
     * catalogue this plugin manages: the sidebar is drawn by Craft, from Craft's bundled set.
     */
    public static function cpIconExists(string $name): bool
    {
        if ($name === '' || strlen($name) > 64 || !preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $name)) {
            return false;
        }

        foreach (["@appicons/$name.svg", "@app/icons/solid/$name.svg", "@app/icons/custom-icons/$name.svg"] as $alias) {
            $path = Craft::getAlias($alias, false);

            if (is_string($path) && is_file($path)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the text is one `<svg>` element, optionally after an XML declaration, comments or a
     * doctype. Checked before the markup goes anywhere near `Html::svg()`, which would otherwise
     * read a string that is not markup as a file path.
     */
    public static function isSvgMarkup(string $svg): bool
    {
        $svg = trim($svg);

        if (!preg_match('/^(<\?xml[^>]*\?>\s*)?(<!--.*?-->\s*)*(<!DOCTYPE[^>]*>\s*)?<svg[\s>]/is', $svg)
            || !preg_match('/<\/svg>\s*$/i', $svg)) {
            return false;
        }

        $previous = libxml_use_internal_errors(true);
        $doc = new \DOMDocument();
        // No network access, no entity expansion.
        $loaded = $doc->loadXML($svg, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $loaded && $doc->documentElement !== null && strtolower($doc->documentElement->localName) === 'svg';
    }

    public function getResolvedLocalPath(): string
    {
        $path = App::parseEnv($this->localPath);

        if (!is_string($path) || $path === '') {
            return '';
        }

        return rtrim(Craft::getAlias($path, false) ?: $path, '/\\');
    }

    public function getResolvedLocalUrl(): string
    {
        $url = App::parseEnv($this->localUrl);

        if (!is_string($url) || $url === '') {
            return '';
        }

        return rtrim(Craft::getAlias($url, false) ?: $url, '/');
    }

    public function getResolvedKitCode(): string
    {
        $code = App::parseEnv($this->kitCode);

        return is_string($code) ? trim($code) : '';
    }

    /** The major version in play, as an integer — 4, 5, 6, 7. Drives class-name spelling. */
    public function getMajorVersion(): int
    {
        if (preg_match('/^(\d+)/', $this->version, $match)) {
            return (int)$match[1];
        }

        return 6;
    }
}
