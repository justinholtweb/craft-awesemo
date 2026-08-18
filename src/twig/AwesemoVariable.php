<?php

namespace justinholtweb\awesemo\twig;

use Craft;
use justinholtweb\awesemo\models\Icon;
use justinholtweb\awesemo\models\IconDefinition;
use justinholtweb\awesemo\models\Source;
use justinholtweb\awesemo\Plugin;
use Twig\Markup;

/**
 * `craft.awesemo` — the template API.
 *
 * Every method is spelled one way only. A bare `icons()` beside a `getIcons()` getter is a trap
 * in Twig, which resolves the bare method first and re-enters it until the C stack gives out.
 */
class AwesemoVariable
{
    /** `craft.awesemo.icon('user')` — the resolved icon, for a template that wants its parts. */
    public function icon(mixed $value): ?Icon
    {
        return Plugin::getInstance()->icons->resolve($value);
    }

    /** `{{ craft.awesemo.render('fa-brands fa-github', { size: 'lg' }) }}`. */
    public function render(mixed $value, array $options = []): Markup
    {
        return Plugin::getInstance()->icons->render($value, $options);
    }

    /** True when this site can actually draw that icon. */
    public function exists(mixed $value): bool
    {
        return Plugin::getInstance()->icons->exists($value);
    }

    /**
     * `{{ craft.awesemo.search('arrow', { style: 'solid' }) }}`.
     *
     * @return IconDefinition[]
     */
    public function search(string $query = '', array $filters = [], int $limit = 60, int $offset = 0): array
    {
        return Plugin::getInstance()->icons->search($query, $filters, $limit, $offset)['icons'];
    }

    /** @return string[] */
    public function styles(): array
    {
        return Plugin::getInstance()->catalog->styles();
    }

    /** @return string[] */
    public function categories(): array
    {
        return Plugin::getInstance()->catalog->categories();
    }

    /**
     * `{{ craft.awesemo.head() }}` — the link tags, for sites that place them by hand.
     *
     * Only needed when delivery is set to manual; in automatic mode Craft's view has already
     * done it, and calling this as well is not a second copy.
     */
    public function head(): Markup
    {
        return Plugin::getInstance()->delivery->headHtml();
    }

    /** @return string[] The stylesheet URLs, for a site that builds its own tags. */
    public function css(): array
    {
        return Plugin::getInstance()->sources->getSource()->cssUrls;
    }

    public function source(): Source
    {
        return Plugin::getInstance()->sources->getSource();
    }

    public function version(): string
    {
        return Plugin::getInstance()->sources->getSource()->version;
    }

    public function spriteUrl(): string
    {
        return Plugin::getInstance()->svg->getSpriteUrl();
    }

    /** `{{ craft.awesemo.upgrade(entry.body) }}` — the filter, for people who prefer functions. */
    public function upgrade(mixed $html, array $options = []): Markup
    {
        return new Markup(
            Plugin::getInstance()->renderer->upgradeHtml((string)$html, $options),
            Craft::$app->charset,
        );
    }

    /** The glyph itself, for the rare case that wants a character rather than an element. */
    public function unicode(mixed $value): string
    {
        return $this->icon($value)?->getUnicode() ?? '';
    }
}
