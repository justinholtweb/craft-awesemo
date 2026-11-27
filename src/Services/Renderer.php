<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Services;

use CraftCms\Cms\Support\Html;
use Illuminate\Support\HtmlString;
use JustinHoltWeb\Awesemo\Models\Icon;
use JustinHoltWeb\Awesemo\Models\RenderOptions;
use JustinHoltWeb\Awesemo\Models\Settings;
use JustinHoltWeb\Awesemo\Plugin;

/**
 * The one place an icon becomes markup.
 *
 * Twig, the field, the CP preview, the rich-text upgrade and the sprite builder all end up here,
 * which is why switching the whole site from web font to inline SVG is a setting rather than a
 * migration.
 */
class Renderer
{
    /** @param array<string, mixed>|RenderOptions|null $options */
    public function render(Icon $icon, array|RenderOptions|null $options = null): HtmlString
    {
        return new HtmlString($this->html($icon, $options));
    }

    /** @param array<string, mixed>|RenderOptions|null $options */
    public function html(Icon $icon, array|RenderOptions|null $options = null): string
    {
        $options = RenderOptions::fromArray($options);
        $settings = Plugin::getInstance()->getSettings();
        $mode = $options->mode ?: $settings->mode;

        // An upload has no glyph in any font, so there is only one way to draw it.
        if ($icon->getIsCustom() && $mode === Settings::MODE_WEBFONT) {
            $mode = Settings::MODE_SVG;
        }

        $html = match ($mode) {
            Settings::MODE_SVG => $this->svg($icon, $options),
            Settings::MODE_SPRITE => $this->sprite($icon, $options),
            default => null,
        };

        // Falling back rather than rendering nothing: a site in SVG mode whose catalogue has no
        // path data still shows icons, as long as the stylesheet is loaded.
        return $html ?? $this->webfont($icon, $options);
    }

    // Web font
    // -------------------------------------------------------------------------

    private function webfont(Icon $icon, RenderOptions $options): string
    {
        if ($icon->getIsCustom()) {
            // Nothing sensible to draw — but leaving a hole in the page with no trace is worse
            // than an empty span the browser inspector can explain.
            return Html::tag('span', '', [
                'class' => array_merge(['awesemo-missing'], $options->getExtraClasses()),
                'data-awesemo' => $icon->getKey(),
                'aria-hidden' => 'true',
            ]);
        }

        $attributes = $this->commonAttributes($icon, $options);
        $attributes['class'] = array_merge($icon->getClasses(), $this->modifierClasses($options), $options->getExtraClasses());

        $tag = $options->tag === 'span' ? 'span' : 'i';

        return Html::tag($tag, '', self::classFirst($attributes));
    }

    // Inline SVG
    // -------------------------------------------------------------------------

    private function svg(Icon $icon, RenderOptions $options): ?string
    {
        $symbol = Plugin::getInstance()->svg->symbolFor($icon);

        if ($symbol === null) {
            return null;
        }

        $attributes = $this->commonAttributes($icon, $options);
        $attributes['class'] = array_merge(
            ['awesemo-icon'],
            $icon->getIsCustom() ? ['fa-custom', 'fa-'.$icon->name] : $icon->getClasses(),
            $this->modifierClasses($options),
            $options->getExtraClasses(),
        );
        $attributes['xmlns'] = 'http://www.w3.org/2000/svg';
        $attributes['viewBox'] = '0 0 '.$symbol['width'].' '.$symbol['height'];

        // Not focusable, because an icon is never a tab stop — the thing it sits inside is.
        $attributes['focusable'] = 'false';

        $inner = $symbol['inner'];

        if ($options->title !== null && $options->title !== '') {
            // Inside an SVG a `title` attribute does nothing; the child element is the tooltip.
            unset($attributes['title']);
            $inner = Html::tag('title', Html::encode($options->title)).$inner;
        }

        return Html::tag('svg', $inner, self::classFirst($attributes));
    }

    private function sprite(Icon $icon, RenderOptions $options): ?string
    {
        $svg = Plugin::getInstance()->svg;

        if ($svg->symbolFor($icon) === null) {
            return null;
        }

        $attributes = $this->commonAttributes($icon, $options);
        $attributes['class'] = array_merge(
            ['awesemo-icon'],
            $icon->getIsCustom() ? ['fa-custom', 'fa-'.$icon->name] : $icon->getClasses(),
            $this->modifierClasses($options),
            $options->getExtraClasses(),
        );
        $attributes['xmlns'] = 'http://www.w3.org/2000/svg';
        $attributes['focusable'] = 'false';

        $inner = '';

        if ($options->title !== null && $options->title !== '') {
            unset($attributes['title']);
            $inner = Html::tag('title', Html::encode($options->title));
        }

        // No viewBox: the symbol carries it, and repeating it here is how sprites end up with
        // every icon cropped to the wrong box.
        $inner .= Html::tag('use', '', ['href' => $svg->getSpriteUrl().'#'.$svg->spriteId($icon->getKey())]);

        return Html::tag('svg', $inner, self::classFirst($attributes));
    }

    // Shared
    // -------------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function commonAttributes(Icon $icon, RenderOptions $options): array
    {
        // Whatever asked for them, attribute names stay attribute names: nothing that could close
        // the tag, and no event handlers. Values are encoded by Html::tag() as usual.
        $attributes = array_filter(
            $options->attributes,
            static fn ($value, $name) => is_string($name)
                && preg_match('/^[A-Za-z_:][A-Za-z0-9_:.-]*$/', $name)
                && ! str_starts_with(strtolower($name), 'on'),
            ARRAY_FILTER_USE_BOTH,
        );

        if ($options->id) {
            $attributes['id'] = $options->id;
        }

        if ($options->title !== null && $options->title !== '') {
            $attributes['title'] = $options->title;
        }

        /**
         * The default is `aria-hidden`, and it is the right default: nearly every icon in a CMS
         * sits beside text that already says what it means, and a screen reader announcing
         * "image, user" before every "Account" link is noise. An icon that carries meaning on its
         * own gets a label, and then it stops being hidden and starts being an image.
         */
        if ($options->label !== null && $options->label !== '') {
            $attributes['role'] = 'img';
            $attributes['aria-label'] = $options->label;
        } else {
            $attributes['aria-hidden'] = 'true';
        }

        $styles = [];

        if ($options->color) {
            $styles[] = 'color:'.$options->color;
        }

        if ($options->rotate !== null && ! in_array((string) $options->rotate, ['90', '180', '270'], true)) {
            // Arbitrary angles go through Font Awesome's own custom property rather than a
            // transform, so `fa-rotate-by` composes with flips and animations.
            $angle = rtrim((string) $options->rotate, 'deg');
            $styles[] = '--fa-rotate-angle:'.$angle.'deg';
        }

        if ($styles) {
            $existing = isset($attributes['style']) ? rtrim((string) $attributes['style'], '; ').';' : '';
            $attributes['style'] = $existing.implode(';', $styles);
        }

        $attributes['data-awesemo'] = $icon->getKey();

        return $attributes;
    }

    /** @return string[] */
    public function modifierClasses(RenderOptions $options): array
    {
        $classes = [];

        if ($options->size) {
            $classes[] = 'fa-'.ltrim($options->size, '-');
        }

        if ($options->fixedWidth) {
            $classes[] = 'fa-fw';
        }

        if ($options->listItem) {
            $classes[] = 'fa-li';
        }

        if ($options->border) {
            $classes[] = 'fa-border';
        }

        if ($options->inverse) {
            $classes[] = 'fa-inverse';
        }

        if ($options->swapOpacity) {
            $classes[] = 'fa-swap-opacity';
        }

        if ($options->pull) {
            $classes[] = 'fa-pull-'.$options->pull;
        }

        if ($options->flip) {
            $classes[] = 'fa-flip-'.$options->flip;
        }

        if ($options->rotate !== null && $options->rotate !== '') {
            $classes[] = in_array((string) $options->rotate, ['90', '180', '270'], true)
                ? 'fa-rotate-'.$options->rotate
                : 'fa-rotate-by';
        }

        if ($options->animation) {
            $classes[] = 'fa-'.ltrim($options->animation, '-');

            if ($options->spinReverse) {
                $classes[] = 'fa-spin-reverse';
            }
        }

        return $classes;
    }

    /**
     * Rewrite Font Awesome markup already sitting in a rich-text value.
     *
     * This is what stops "switch the site to SVG mode" from meaning "and everything an author
     * ever wrote in CKEditor stays a web font icon". Only touches `<i>`/`<span>` elements that
     * carry an `fa-` class, and leaves their surrounding markup exactly as it was.
     *
     * @param  array<string, mixed>|RenderOptions|null  $options
     */
    public function upgradeHtml(string $html, array|RenderOptions|null $options = null): string
    {
        if ($html === '' || ! str_contains($html, 'fa-')) {
            return $html;
        }

        $options = RenderOptions::fromArray($options);

        return preg_replace_callback(
            // `em` as well as `i` and `span`: Redactor rewrites `<i>` to `<em>`, so a site that
            // has been running one for years has icons in all three.
            '~<(i|span|em)\b([^>]*\bclass\s*=\s*(["\'])([^"\']*\bfa-[^"\']*)\3[^>]*)>\s*</\1>~i',
            function (array $match) use ($options) {
                $classes = $match[4];
                $icon = Plugin::getInstance()->icons->resolve($classes, false);

                if ($icon === null) {
                    return $match[0];
                }

                // Whatever else the author's classes said — sizes, spins, utility classes from
                // the site's own CSS — is kept: the parse throws away modifiers, so they are
                // re-attached here rather than silently lost.
                $extra = $this->foreignClasses($classes, $icon);

                return $this->html($icon, $options->merge($extra ? ['class' => $extra] : []));
            },
            $html,
        ) ?? $html;
    }

    /** @return string[] Classes on an authored icon that are not the icon's own name or style. */
    private function foreignClasses(string $classes, Icon $icon): array
    {
        $own = array_merge($icon->getClasses(), ['fa', 'fas', 'far', 'fal', 'fat', 'fad', 'fab']);
        $kept = [];

        foreach (preg_split('/\s+/', trim($classes)) ?: [] as $class) {
            if ($class !== '' && ! in_array($class, $own, true) && $class !== 'fa-'.$icon->name) {
                $kept[] = $class;
            }
        }

        return $kept;
    }

    /**
     * `class` first, as Craft 5's Html::tag() ordered it, so markup rendered by Awesemo 6 is
     * byte-for-byte what Awesemo 5 rendered — rich text, caches and tests compare it as a string.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private static function classFirst(array $attributes): array
    {
        if (! array_key_exists('class', $attributes)) {
            return $attributes;
        }

        return ['class' => $attributes['class']] + $attributes;
    }
}
