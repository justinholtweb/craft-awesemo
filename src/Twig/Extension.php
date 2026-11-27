<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Twig;

use Illuminate\Support\HtmlString;
use JustinHoltWeb\Awesemo\Models\Icon;
use JustinHoltWeb\Awesemo\Plugin;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * `awesemo()`, `|awesemo` and `|awesemoIcons`.
 *
 * One call renders an icon however this site renders icons — web font, inline SVG or a sprite
 * reference — so switching the whole site over is a setting rather than a find-and-replace
 * through every template.
 */
class Extension extends AbstractExtension
{
    public function getFunctions(): array
    {
        $functions = [
            new TwigFunction('awesemo', [$this, 'render'], ['is_safe' => ['html']]),
        ];

        // `icon` is a good name and a common one — a site with its own `icon()` macro would find
        // this one shadowing it — so it is opt-in.
        if (Plugin::getInstance()->getSettings()->registerIconFunction) {
            $functions[] = new TwigFunction('icon', [$this, 'render'], ['is_safe' => ['html']]);
        }

        return $functions;
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('awesemo', [$this, 'render'], ['is_safe' => ['html']]),
            new TwigFilter('awesemoIcons', [$this, 'upgrade'], ['is_safe' => ['html']]),
        ];
    }

    /**
     * `{{ awesemo('user') }}`, `{{ 'brands:github'|awesemo({ size: '2x' }) }}`, `{{ entry.icon|awesemo }}`.
     *
     * @param  array<string, mixed>  $options
     */
    public function render(mixed $value, array $options = []): HtmlString
    {
        if ($value instanceof Icon) {
            return $value->render($options);
        }

        return Plugin::getInstance()->icons->render($value, $options);
    }

    /**
     * `{{ entry.body|awesemoIcons }}` — rewrite Font Awesome markup already in a rich-text value.
     *
     * The reason a site can move to inline SVG without orphaning everything an author wrote in
     * CKEditor last year.
     *
     * @param  array<string, mixed>  $options
     */
    public function upgrade(mixed $value, array $options = []): HtmlString
    {
        $html = (string) $value;

        return new HtmlString(Plugin::getInstance()->renderer->upgradeHtml($html, $options));
    }
}
