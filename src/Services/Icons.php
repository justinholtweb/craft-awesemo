<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;
use JustinHoltWeb\Awesemo\Helpers\Names;
use JustinHoltWeb\Awesemo\Models\Icon;
use JustinHoltWeb\Awesemo\Models\IconDefinition;
use JustinHoltWeb\Awesemo\Models\RenderOptions;
use JustinHoltWeb\Awesemo\Plugin;

/**
 * Turning what somebody wrote into an icon that exists.
 *
 * The catalogue knows what exists; {@see Names} knows how names are spelled; this is where the
 * two meet and the judgement calls live — which style did they mean, is this an old v4 name, is
 * this one of the site's own uploads, and what should happen when the answer is "none of those".
 */
class Icons
{
    /** @var array<string, Icon|false> */
    private array $resolved = [];

    /** @var array<string, true> Names asked for and not found, for the health screen. */
    private array $misses = [];

    /**
     * The one entry point. Everything that renders an icon comes through here.
     *
     * Returns null rather than throwing: one bad icon name in a template should cost an icon,
     * not the page.
     */
    public function resolve(mixed $value, bool $allowFallback = true): ?Icon
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }

        $memo = is_string($value) ? $value : null;

        if ($memo !== null && array_key_exists($memo, $this->resolved)) {
            $result = $this->resolved[$memo];

            return $result === false ? null : $result;
        }

        $icon = $this->resolveUncached($value);

        if ($icon === null && $allowFallback) {
            $icon = $this->fallback();
        }

        if ($memo !== null) {
            $this->resolved[$memo] = $icon ?? false;
        }

        return $icon;
    }

    private function resolveUncached(mixed $value): ?Icon
    {
        $options = null;
        $requestedStyle = null;
        $requestedFamily = null;

        if ($value instanceof Icon) {
            $name = $value->name;
            $requestedStyle = $value->style;
            $requestedFamily = $value->family;
            $options = $value->options;
        } elseif (is_array($value)) {
            $icon = Icon::fromArray($value);

            if ($icon === null) {
                return null;
            }

            $name = $icon->name;
            $requestedStyle = $icon->style;
            $requestedFamily = $icon->family;
            $options = $icon->options;
        } elseif (is_string($value)) {
            // The parse is the only place that can tell "they said solid" from "they said
            // nothing", and that difference decides whether we may pick a style for them.
            $parsed = Names::parse($value);
            $name = $parsed['name'];
            $requestedStyle = $parsed['style'];
            $requestedFamily = $parsed['family'];
        } else {
            return null;
        }

        if ($name === '') {
            return null;
        }

        $settings = Plugin::getInstance()->getSettings();
        $catalog = Plugin::getInstance()->catalog;

        // A site's own upload wins on its own name, and is the only thing that can answer to
        // `custom:` — otherwise an upload called `user` would shadow Font Awesome's.
        $custom = $settings->allowCustomIcons ? Plugin::getInstance()->customIcons->find($name) : null;

        if ($custom && ($requestedFamily === 'custom' || $requestedStyle === 'custom' || ! $catalog->has($name))) {
            return new Icon(name: $name, style: 'custom', family: 'custom', options: $options);
        }

        if (! $catalog->has($name)) {
            $alias = $catalog->aliasTarget($name);

            if ($alias !== null && $catalog->has($alias)) {
                $name = $alias;
            } elseif ($settings->resolveLegacyNames && ($shim = $catalog->shim($name)) !== null) {
                // v4 and v5 names: `fa fa-thumbs-o-up` becomes `fa-regular fa-thumbs-up`. An
                // explicit style in the old markup is not worth keeping — v4 had one style, and
                // the shim knows which style the icon actually landed in.
                $name = $shim['name'];
                $requestedStyle = $shim['style'];
                $requestedFamily = $shim['family'];
            } elseif ($catalog->getIsBuilt()) {
                $this->miss($name);

                return null;
            }
        }

        $definition = $catalog->definition($name);
        $style = $requestedStyle;

        if ($style === null || $style === '') {
            $style = $definition
                ? $definition->preferredStyle($settings->defaultStyle)
                : $settings->defaultStyle;
        } elseif ($definition && $catalog->getHasStyleData() && ! $definition->hasStyle($style)) {
            // Asked for a style this icon does not come in — the free set's regular and light are
            // full of these. Render the icon in a style it does have rather than a blank square,
            // and say so in the log, because the author's markup is what needs changing.
            $downgraded = $definition->preferredStyle($settings->defaultStyle);

            if ($settings->warnOnUnknownIcons) {
                Log::info(Plugin::LOG_PREFIX."fa-{$name} is not available in {$style}; rendered as {$downgraded}.");
            }

            $style = $downgraded;
        }

        $family = $requestedFamily ?: $settings->defaultFamily;

        if ($style === 'brands') {
            $family = 'brands';
        }

        return new Icon(name: $name, style: $style, family: $family, options: $options);
    }

    /**
     * Convenience for templates and fields: resolve, then render, in one step.
     *
     * @param  array<string, mixed>|RenderOptions|null  $options
     */
    public function render(mixed $value, array|RenderOptions|null $options = null): HtmlString
    {
        $icon = $this->resolve($value);

        if ($icon === null) {
            return new HtmlString('');
        }

        return $icon->render($options);
    }

    public function definition(string $name, bool $custom = false): ?IconDefinition
    {
        if ($custom) {
            return Plugin::getInstance()->customIcons->find($name)?->toDefinition();
        }

        return Plugin::getInstance()->catalog->definition($name)
            ?? Plugin::getInstance()->customIcons->find($name)?->toDefinition();
    }

    public function exists(mixed $value): bool
    {
        return $this->resolve($value, false) !== null;
    }

    /**
     * Search everything an author can insert — the catalogue plus this site's uploads.
     *
     * @param  array<string, mixed>  $filters
     * @return array{icons: IconDefinition[], total: int}
     */
    public function search(string $query = '', array $filters = [], int $limit = 120, int $offset = 0): array
    {
        $style = $filters['style'] ?? null;

        if ($style === 'custom') {
            $custom = Plugin::getInstance()->customIcons->search($query);

            return [
                'icons' => array_slice($custom, $offset, $limit),
                'total' => count($custom),
            ];
        }

        $results = Plugin::getInstance()->catalog->search($query, $filters, $limit, $offset);

        // Uploads sort first on the first page only: they are the site's own, there are rarely
        // many, and pushing them behind 2,000 Font Awesome icons hides them completely.
        if ($offset === 0 && ! $style && Plugin::getInstance()->getSettings()->allowCustomIcons) {
            $custom = Plugin::getInstance()->customIcons->search($query);

            if ($custom) {
                $results['icons'] = array_merge($custom, array_slice($results['icons'], 0, max(0, $limit - count($custom))));
                $results['total'] += count($custom);
            }
        }

        return $results;
    }

    /** @return string[] */
    public function getMisses(): array
    {
        return array_keys($this->misses);
    }

    private function miss(string $name): void
    {
        $this->misses[$name] = true;

        if (Plugin::getInstance()->getSettings()->warnOnUnknownIcons) {
            Log::warning(Plugin::LOG_PREFIX."No icon called fa-{$name} in this catalogue.");
        }
    }

    private function fallback(): ?Icon
    {
        $fallback = trim((string) Plugin::getInstance()->getSettings()->fallbackIcon);

        if ($fallback === '') {
            return null;
        }

        // Resolved without a fallback of its own, or a mistyped fallback setting would recurse.
        return $this->resolve($fallback, false);
    }
}
