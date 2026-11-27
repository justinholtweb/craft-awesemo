<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Models;

use CraftCms\Aliases\Aliases;
use CraftCms\Cms\Cp\Icons;
use CraftCms\Cms\Plugin\PluginSettings;
use CraftCms\Cms\Support\Env;
use DOMDocument;
use Override;
use Throwable;

use function CraftCms\Cms\t;

/**
 * Plugin settings.
 *
 * Nothing here is `required`. A required rule makes saving settings fail wholesale, so a fresh
 * install could not save *any* setting until that one field was filled in — values are validated
 * for correctness when present instead.
 *
 * Text settings are nullable, because Laravel turns a blank field into null before Craft assigns
 * it. Saved under the same project config keys as Awesemo 5, so an upgrade keeps them, and
 * `config/craft/awesemo.php` still overrides them.
 */
class Settings extends PluginSettings
{
    public const string SOURCE_CDN = 'cdn';

    public const string SOURCE_KIT = 'kit';

    public const string SOURCE_LOCAL = 'local';

    public const string SOURCE_NONE = 'none';

    public const string MODE_WEBFONT = 'webfont';

    public const string MODE_SVG = 'svg';

    public const string MODE_SPRITE = 'sprite';

    public const string DELIVERY_AUTO = 'auto';

    public const string DELIVERY_MANUAL = 'manual';

    public const string DELIVERY_OFF = 'off';

    /** The largest pasted SVG icon accepted, in bytes. */
    public const int MAX_NAV_SVG_BYTES = 20000;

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
    public ?string $kitCode = null;

    /**
     * Path to a self-hosted Font Awesome package: the directory holding `css/`, `webfonts/` and
     * (for SVG mode and full search) `metadata/`. Aliases are resolved, so `@webroot/fontawesome`
     * works.
     */
    public ?string $localPath = '@webroot/fontawesome';

    /** The public URL that path is served from. */
    public ?string $localUrl = '/fontawesome';

    // Delivery
    // -------------------------------------------------------------------------

    /**
     * `auto` registers the stylesheet (or kit script) on every site request, `manual` waits for
     * `{{ craft.awesemo.head() }}`, `off` never registers anything.
     */
    public string $delivery = self::DELIVERY_AUTO;

    /**
     * Which CSS files to load: `all`, or a subset like `['fontawesome', 'solid', 'brands']`.
     *
     * @var list<string>
     */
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
    public ?string $fallbackIcon = null;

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

    /**
     * Rebuild a stale catalogue once a week from Laravel's scheduler (`php artisan schedule:run`),
     * so patch releases of the version range arrive without anyone asking.
     */
    public bool $scheduleCatalogRefresh = true;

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

    #[Override]
    public function getRules(): array
    {
        return [
            'source' => ['in:'.implode(',', [self::SOURCE_CDN, self::SOURCE_KIT, self::SOURCE_LOCAL, self::SOURCE_NONE])],
            'version' => ['string', 'regex:/^(latest|\d+(\.\d+){0,2})$/'],
            'cdnProvider' => ['in:jsdelivr,cdnjs'],
            'kitCode' => ['nullable', 'string', 'max:200'],
            'localPath' => ['nullable', 'string', 'max:500'],
            'localUrl' => ['nullable', 'string', 'max:500'],
            'delivery' => ['in:'.implode(',', [self::DELIVERY_AUTO, self::DELIVERY_MANUAL, self::DELIVERY_OFF])],
            'cssFiles' => ['array'],
            'preload' => ['boolean'],
            'sri' => ['boolean'],
            'dedupe' => ['boolean'],
            'loadV4Shim' => ['boolean'],
            'mode' => ['in:'.implode(',', [self::MODE_WEBFONT, self::MODE_SVG, self::MODE_SPRITE])],
            'defaultStyle' => ['string', 'max:32'],
            'defaultFamily' => ['string', 'max:32'],
            'resolveLegacyNames' => ['boolean'],
            'fallbackIcon' => ['nullable', 'string', 'max:200'],
            'registerIconFunction' => ['boolean'],
            'spriteRoute' => ['boolean'],
            'catalogMaxAge' => ['integer', 'min:0'],
            'allowCustomIcons' => ['boolean'],
            'warnOnUnknownIcons' => ['boolean'],
            'scheduleCatalogRefresh' => ['boolean'],
            'navLabel' => ['nullable', 'string', 'max:64'],
            'navIcon' => ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9\-]+(:[a-z0-9\-]+)?$/'],
            'navIconSvg' => ['nullable', 'string', 'max:'.self::MAX_NAV_SVG_BYTES],
        ];
    }

    #[Override]
    public function getMessages(): array
    {
        return [
            'version.regex' => t('Use a version like 6, 6.7 or 6.7.2 — or “latest”.', category: 'awesemo'),
            'navIcon.regex' => t('Choose an icon from the icon picker.', category: 'awesemo'),
        ];
    }

    /**
     * Blank means "use the default", stored as null; and Craft's checkbox groups and editable
     * tables post shapes that are not a list of strings, so `cssFiles` is normalised before the
     * rules see it.
     */
    #[Override]
    public function prepareForValidation(): void
    {
        foreach (['navLabel', 'navIcon', 'navIconSvg', 'kitCode', 'fallbackIcon'] as $attribute) {
            $value = trim((string) $this->$attribute);
            $this->$attribute = $value === '' ? null : $value;
        }

        $this->cssFiles = self::normalizeCssFiles($this->cssFiles);
    }

    /**
     * The rules, then the checks that need more than one setting or the filesystem — which only
     * run on a full validation, like Caffeine's models.
     */
    #[Override]
    public function validate(array|string|null $attributeNames = null, bool $clearErrors = true, bool $throw = false): bool
    {
        $this->prepareForValidation();
        parent::validate($attributeNames, $clearErrors);

        $only = $attributeNames === null ? null : (array) $attributeNames;
        $runs = fn (string ...$attributes) => $only === null || array_intersect($attributes, $only) !== [];

        if ($runs('kitCode')) {
            $this->checkKit();
        }

        if ($runs('localPath', 'localUrl')) {
            $this->checkLocal();
        }

        if ($runs('navIcon') && $this->navIcon !== null && ! $this->errors()->has('navIcon') && ! self::cpIconExists($this->navIcon)) {
            $this->errors()->add('navIcon', t('Choose an icon from the icon picker.', category: 'awesemo'));
        }

        if ($runs('navIconSvg') && $this->navIconSvg !== null && ! $this->errors()->has('navIconSvg') && ! self::isSvgMarkup($this->navIconSvg)) {
            $this->errors()->add('navIconSvg', t('Paste a single <svg> element.', category: 'awesemo'));
        }

        return $this->errors()->isEmpty();
    }

    public function addError(string $attribute, string $message): void
    {
        $this->errors()->add($attribute, $message);
    }

    /** @return array<string, list<string>>|list<string> */
    public function getErrors(?string $attribute = null): array
    {
        return $attribute === null ? $this->errors()->getMessages() : $this->errors()->get($attribute);
    }

    /**
     * @return list<string>
     */
    public static function normalizeCssFiles(mixed $value): array
    {
        $files = [];

        foreach ((array) $value as $key => $item) {
            if (is_array($item)) {
                $item = $item['value'] ?? $item['file'] ?? null;
            } elseif (is_bool($item) || $item === '1') {
                // Checkbox group: the key is the value.
                $item = $item ? $key : null;
            }

            $item = is_string($item) ? trim($item) : null;

            if ($item !== null && $item !== '') {
                $files[] = $item;
            }
        }

        return $files ?: ['all'];
    }

    private function checkKit(): void
    {
        if ($this->kitCode !== null && ! preg_match('/^[a-z0-9]+$/i', $this->kitCode) && ! str_starts_with($this->kitCode, '$')) {
            $this->addError('kitCode', t('A kit code is the code on its own, not the whole script URL.', category: 'awesemo'));
        }

        if ($this->source === self::SOURCE_KIT && ($this->kitCode ?? '') === '') {
            $this->addError('kitCode', t('A kit needs its code before it can load.', category: 'awesemo'));
        }
    }

    private function checkLocal(): void
    {
        if ($this->source !== self::SOURCE_LOCAL) {
            return;
        }

        $path = $this->getResolvedLocalPath();

        if ($path === '' || ! is_dir($path)) {
            $this->addError('localPath', t('No directory at {path}.', ['path' => $path ?: '—'], category: 'awesemo'));
        } elseif (! is_dir($path.DIRECTORY_SEPARATOR.'css')) {
            $this->addError('localPath', t('That directory has no css/ folder — point at the unzipped Font Awesome package itself.', category: 'awesemo'));
        }

        if (trim((string) $this->localUrl) === '') {
            $this->addError('localUrl', t('Self-hosted files need the URL they are served from.', category: 'awesemo'));
        }
    }

    /**
     * Whether a name is one of the icons Craft's own icon picker offers — or a custom icon set's
     * `set:name`, which is checked when it is drawn. Not the Font Awesome catalogue this plugin
     * manages: the sidebar is drawn by Craft, from Craft's set.
     */
    public static function cpIconExists(string $name): bool
    {
        if ($name === '' || strlen($name) > 64) {
            return false;
        }

        if (str_contains($name, ':')) {
            return (bool) preg_match('/^[a-z0-9\-]+:[a-z0-9\-]+$/', $name);
        }

        if (! preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $name)) {
            return false;
        }

        try {
            return is_file(Icons::resolveIconPath($name));
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Whether the text is one `<svg>` element, optionally after an XML declaration, comments or a
     * doctype. Checked before the markup goes anywhere near `Html::svg()`, which would otherwise
     * read a string that is not markup as a file path.
     */
    public static function isSvgMarkup(string $svg): bool
    {
        $svg = trim($svg);

        if (! preg_match('/^(<\?xml[^>]*\?>\s*)?(<!--.*?-->\s*)*(<!DOCTYPE[^>]*>\s*)?<svg[\s>]/is', $svg)
            || ! preg_match('/<\/svg>\s*$/i', $svg)) {
            return false;
        }

        $previous = libxml_use_internal_errors(true);
        $doc = new DOMDocument;

        try {
            // No network access, no entity expansion.
            $loaded = $doc->loadXML($svg, LIBXML_NONET);
        } catch (Throwable) {
            $loaded = false;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return $loaded && $doc->documentElement !== null && strtolower($doc->documentElement->localName) === 'svg';
    }

    public function getResolvedLocalPath(): string
    {
        $path = Env::parse($this->localPath ?? '');

        if (! is_string($path) || $path === '') {
            return '';
        }

        return rtrim(Aliases::get($path, false) ?: $path, '/\\');
    }

    public function getResolvedLocalUrl(): string
    {
        $url = Env::parse($this->localUrl ?? '');

        if (! is_string($url) || $url === '') {
            return '';
        }

        return rtrim(Aliases::get($url, false) ?: $url, '/');
    }

    public function getResolvedKitCode(): string
    {
        $code = Env::parse($this->kitCode ?? '');

        return is_string($code) ? trim($code) : '';
    }

    /** The major version in play, as an integer — 4, 5, 6, 7. Drives class-name spelling. */
    public function getMajorVersion(): int
    {
        if (preg_match('/^(\d+)/', $this->version, $match)) {
            return (int) $match[1];
        }

        return 6;
    }
}
