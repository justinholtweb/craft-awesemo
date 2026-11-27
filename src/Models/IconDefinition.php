<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Models;

/**
 * One icon as the catalogue knows it — not as anyone is rendering it.
 *
 * Deliberately a plain object over an array: the catalogue is the one place in the plugin where a
 * typo in a key would otherwise turn into a silently missing search term.
 */
class IconDefinition
{
    public function __construct(
        public string $name,
        public string $label = '',
        /** @var string[] Styles this icon exists in: solid, regular, light, thin, duotone, brands. */
        public array $styles = ['solid'],
        /** @var string[] Families: classic, sharp, duotone, brands. */
        public array $families = ['classic'],
        /** The code point, without the backslash: `f007`. */
        public string $unicode = '',
        /** @var string[] Free-text search terms from Font Awesome's own metadata. */
        public array $terms = [],
        /** @var string[] */
        public array $categories = [],
        /** @var string[] Other names that resolve here. */
        public array $aliases = [],
        /** True for an icon uploaded to this site rather than shipped by Font Awesome. */
        public bool $custom = false,
    ) {}

    public function getLabel(): string
    {
        return $this->label !== '' ? $this->label : ucwords(str_replace('-', ' ', $this->name));
    }

    public function hasStyle(string $style): bool
    {
        return in_array($style, $this->styles, true);
    }

    /** The style to use when the caller did not name one: their preference if it exists, else ours. */
    public function preferredStyle(string $preferred = 'solid'): string
    {
        if ($this->hasStyle($preferred)) {
            return $preferred;
        }

        // Brands are only ever brands, and an icon that only exists in one style should render in
        // that style rather than fail because the site default is something else.
        foreach (['brands', 'solid', 'regular', 'light', 'thin', 'duotone'] as $style) {
            if ($this->hasStyle($style)) {
                return $style;
            }
        }

        return $this->styles[0] ?? $preferred;
    }

    public function getUnicodeChar(): string
    {
        if ($this->unicode === '' || ! preg_match('/^[0-9a-f]{4,6}$/i', $this->unicode)) {
            return '';
        }

        return mb_convert_encoding('&#x'.$this->unicode.';', 'UTF-8', 'HTML-ENTITIES');
    }

    /** @return array<string, mixed> The shape stored in `catalog-<key>.json`. */
    public function forStorage(): array
    {
        return array_filter([
            'l' => $this->label !== '' && $this->label !== ucwords(str_replace('-', ' ', $this->name)) ? $this->label : null,
            's' => $this->styles,
            'f' => $this->families === ['classic'] ? null : $this->families,
            'u' => $this->unicode ?: null,
            't' => $this->terms ?: null,
            'c' => $this->categories ?: null,
            'a' => $this->aliases ?: null,
        ], static fn ($value) => $value !== null);
    }

    /** @param array<string, mixed> $stored */
    public static function fromStorage(string $name, array $stored): self
    {
        return new self(
            name: $name,
            label: (string) ($stored['l'] ?? ''),
            styles: (array) ($stored['s'] ?? ['solid']),
            families: (array) ($stored['f'] ?? ['classic']),
            unicode: (string) ($stored['u'] ?? ''),
            terms: (array) ($stored['t'] ?? []),
            categories: (array) ($stored['c'] ?? []),
            aliases: (array) ($stored['a'] ?? []),
        );
    }

    /** @return array<string, mixed> What the picker and the CP browser consume. */
    public function forJson(): array
    {
        return [
            'name' => $this->name,
            'label' => $this->getLabel(),
            'styles' => $this->styles,
            'families' => $this->families,
            'unicode' => $this->unicode,
            'terms' => $this->terms,
            'categories' => $this->categories,
            'custom' => $this->custom,
        ];
    }
}
