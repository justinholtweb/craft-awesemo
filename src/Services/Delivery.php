<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Services;

use CraftCms\Cms\Support\Facades\HtmlStack;
use CraftCms\Cms\Support\Html;
use Illuminate\Support\HtmlString;
use JustinHoltWeb\Awesemo\Models\Settings;
use JustinHoltWeb\Awesemo\Plugin;

/**
 * Getting Font Awesome onto the page — once.
 *
 * The "once" is the whole point. Two copies of Font Awesome on one page is the single most
 * common way icons break in a CMS: whichever stylesheet loads last owns the class names, and if
 * it is an older major then half the site's icons quietly turn into blank rectangles. So this
 * service both registers the right one and removes the others.
 */
class Delivery
{
    private bool $registered = false;

    /** @var string[] Patterns that identify a Font Awesome stylesheet or kit that is not ours. */
    private const FOREIGN_PATTERNS = [
        'fontawesome',
        'font-awesome',
        'fa-svg-with-js',
        'fontawesome-free',
        'fontawesome-pro',
    ];

    public function getShouldAutoRegister(): bool
    {
        $settings = Plugin::getInstance()->getSettings();

        return $settings->delivery === Settings::DELIVERY_AUTO
            && Plugin::getInstance()->sources->getSource()->getIsDelivering();
    }

    /**
     * Register the stylesheet (or the kit script) with the view.
     *
     * Idempotent — a template calling `head()` in `auto` mode gets nothing extra rather than a
     * second copy of what this exists to prevent.
     */
    public function register(): void
    {
        if ($this->registered) {
            return;
        }

        $settings = Plugin::getInstance()->getSettings();

        if ($settings->delivery === Settings::DELIVERY_OFF) {
            return;
        }

        $source = Plugin::getInstance()->sources->getSource();

        if (! $source->getIsDelivering()) {
            $this->registerRuntimeCss();
            $this->registered = true;

            return;
        }

        if ($source->preconnect) {
            HtmlStack::linkTag(['rel' => 'preconnect', 'href' => $source->preconnect, 'crossorigin' => ''], 'awesemo-preconnect');
        }

        foreach ($source->cssUrls as $url) {
            $options = ['crossorigin' => 'anonymous', 'referrerpolicy' => 'no-referrer'];

            if ($settings->sri && isset($source->integrity[$url])) {
                $options['integrity'] = $source->integrity[$url];
            }

            if ($settings->preload) {
                HtmlStack::linkTag(['rel' => 'preload', 'as' => 'style', 'href' => $url, 'crossorigin' => 'anonymous'], 'awesemo-preload-'.md5($url));
            }

            HtmlStack::cssFile($url, $options, 'awesemo-'.md5($url));
        }

        foreach ($source->jsUrls as $url) {
            // A kit is a script that writes its own CSS, and it must not block rendering.
            HtmlStack::jsFile($url, ['crossorigin' => 'anonymous', 'defer' => true], 'awesemo-'.md5($url));
        }

        $this->registerRuntimeCss();
        $this->registered = true;
    }

    /**
     * The markup for `{{ craft.awesemo.head() }}`, for sites that would rather place the tags
     * themselves than let the delivery middleware do it.
     */
    public function headHtml(): HtmlString
    {
        $source = Plugin::getInstance()->sources->getSource();
        $settings = Plugin::getInstance()->getSettings();
        $tags = [];

        if ($source->preconnect) {
            $tags[] = Html::tag('link', '', ['rel' => 'preconnect', 'href' => $source->preconnect, 'crossorigin' => true]);
        }

        foreach ($source->cssUrls as $url) {
            $attributes = ['rel' => 'stylesheet', 'href' => $url, 'crossorigin' => 'anonymous'];

            if ($settings->sri && isset($source->integrity[$url])) {
                $attributes['integrity'] = $source->integrity[$url];
            }

            $tags[] = Html::tag('link', '', $attributes);
        }

        foreach ($source->jsUrls as $url) {
            $tags[] = Html::tag('script', '', ['src' => $url, 'crossorigin' => 'anonymous', 'defer' => true]);
        }

        $this->registered = true;

        return new HtmlString(implode("\n", $tags));
    }

    /**
     * Awesemo's own few rules.
     *
     * Only registered when they are load-bearing: in SVG or sprite mode with no Font Awesome
     * stylesheet on the page, `fa-2x`, `fa-fw` and `fa-spin` have nothing defining them, and an
     * inline `<svg>` with no sizing rules renders at whatever the browser feels like.
     */
    private function registerRuntimeCss(): void
    {
        $settings = Plugin::getInstance()->getSettings();

        if ($settings->mode === Settings::MODE_WEBFONT) {
            return;
        }

        $source = Plugin::getInstance()->sources->getSource();

        if ($source->cssUrls !== [] && $settings->delivery !== Settings::DELIVERY_OFF) {
            return;
        }

        HtmlStack::cssFile($this->runtimeCssUrl(), [], 'awesemo-runtime');
    }

    /**
     * The control panel's copy.
     *
     * Registered regardless of the delivery setting: that setting is about the site's pages, and
     * a picker that cannot draw its icons is broken whatever the front end is doing.
     */
    public function registerCp(): void
    {
        $source = Plugin::getInstance()->sources->getSource();

        foreach ($source->getCpCssUrls() as $url) {
            HtmlStack::cssFile($url, ['crossorigin' => 'anonymous'], 'awesemo-cp-'.md5($url));
        }

        foreach ($source->jsUrls as $url) {
            HtmlStack::jsFile($url, ['crossorigin' => 'anonymous', 'defer' => true], 'awesemo-cp-'.md5($url));
        }
    }

    /** Awesemo's few front-end rules (sizes, spins, fixed width) for SVG and sprite modes. */
    public function runtimeCssUrl(): string
    {
        $plugin = Plugin::getInstance();

        return $plugin->asset('css/awesemo.css').'?v='.substr(md5((string) $plugin->version), 0, 8);
    }

    // Duplicate removal
    // -------------------------------------------------------------------------

    /**
     * Strip other people's Font Awesome out of a finished page.
     *
     * Deliberately narrow: only `<link rel=stylesheet>` and `<script src>` elements whose URL
     * looks like a Font Awesome distribution, and never the ones this plugin just added. A site
     * that wants its own copy can turn this off or set the source to `none`.
     */
    public function dedupe(string $html): string
    {
        $source = Plugin::getInstance()->sources->getSource();
        $ours = array_merge($source->cssUrls, $source->jsUrls);

        $strip = function (array $match) use ($ours): string {
            $tag = $match[0];
            $url = $match['url'] ?? '';

            foreach ($ours as $our) {
                if ($url === $our || str_contains($tag, $our)) {
                    return $tag;
                }
            }

            $haystack = strtolower($url);

            foreach (self::FOREIGN_PATTERNS as $pattern) {
                if (str_contains($haystack, $pattern)) {
                    return '';
                }
            }

            return $tag;
        };

        $html = preg_replace_callback(
            '~<link\b[^>]*\bhref\s*=\s*["\'](?<url>[^"\']+)["\'][^>]*>~i',
            static function (array $match) use ($strip) {
                $tag = strtolower($match[0]);

                // A stylesheet, or a preload of one: leaving the preload behind would keep
                // downloading a second copy of Font Awesome that nothing then uses.
                $loadsStyles = str_contains($tag, 'stylesheet')
                    || (preg_match('~rel\s*=\s*["\']?(preload|prefetch)~', $tag) && preg_match('~as\s*=\s*["\']?(style|font)~', $tag));

                return $loadsStyles ? $strip($match) : $match[0];
            },
            $html,
        ) ?? $html;

        return preg_replace_callback(
            '~<script\b[^>]*\bsrc\s*=\s*["\'](?<url>[^"\']+)["\'][^>]*>\s*</script>~i',
            $strip,
            $html,
        ) ?? $html;
    }

    /** How many foreign copies are on a page — the health screen counts without removing. */
    public function countForeign(string $html): int
    {
        $before = substr_count($html, '<link') + substr_count($html, '<script');
        $after = $this->dedupe($html);

        return $before - (substr_count($after, '<link') + substr_count($after, '<script'));
    }
}
