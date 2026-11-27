<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Models;

use CraftCms\Cms\Support\Json;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;
use JsonSerializable;
use JustinHoltWeb\Awesemo\Helpers\Names;
use JustinHoltWeb\Awesemo\Plugin;
use Stringable;

/**
 * One icon, as a template or a field holds it.
 *
 * Three strings and a bag of render options. There is no element type behind this on purpose:
 * an icon has no ownership, no URL, no revisions and nothing worth versioning in project config,
 * so a table and an index would be ceremony around two strings.
 *
 * `{{ entry.icon }}` renders, because `__toString()` renders — the single most common thing
 * anyone wants to do with one of these should not need a method call.
 */
class Icon implements JsonSerializable, Stringable
{
    public function __construct(
        public string $name = '',
        public string $style = 'solid',
        public string $family = 'classic',
        public ?RenderOptions $options = null,
    ) {
        $this->normalize();
    }

    /**
     * Anything an icon might arrive as: a class string, a `style:name` string, an array from a
     * field, JSON from the database, or an Icon that has already been through here.
     */
    public static function fromValue(mixed $value): ?self
    {
        if ($value instanceof self) {
            return $value;
        }

        if ($value === null || $value === '' || $value === []) {
            return null;
        }

        if (is_string($value)) {
            $trimmed = trim($value);

            if ($trimmed === '') {
                return null;
            }

            if (str_starts_with($trimmed, '{')) {
                $decoded = Json::decodeIfJson($trimmed);

                if (is_array($decoded)) {
                    return self::fromArray($decoded);
                }
            }

            $parsed = Names::parse($trimmed);

            if ($parsed['name'] === '') {
                return null;
            }

            return new self(
                name: $parsed['name'],
                style: $parsed['style'] ?? 'solid',
                family: $parsed['family'] ?? 'classic',
            );
        }

        if (is_array($value)) {
            return self::fromArray($value);
        }

        return null;
    }

    /** @param array<string, mixed> $value */
    public static function fromArray(array $value): ?self
    {
        $name = Names::normalizeName((string) ($value['name'] ?? $value['icon'] ?? ''));

        if ($name === '') {
            return null;
        }

        $icon = new self(
            name: $name,
            style: (string) ($value['style'] ?? 'solid'),
            family: (string) ($value['family'] ?? 'classic'),
        );

        $options = $value['options'] ?? null;

        if (is_string($options)) {
            $options = Json::decodeIfJson($options);
        }

        // Everything that reaches here is a stored value or one about to be stored, so its
        // options are content, not code: presentational ones only.
        $options = is_array($options) ? RenderOptions::sanitizeStored($options) : [];

        if ($options) {
            $icon->options = RenderOptions::fromArray($options);
        }

        return $icon;
    }

    /** `solid:user`, `sharp-regular:bell`, `brands:github`, `custom:acme-logo`. */
    public function getKey(): string
    {
        if ($this->family === 'classic' || $this->family === 'brands' || $this->family === 'custom') {
            return $this->style.':'.$this->name;
        }

        return $this->family.'-'.$this->style.':'.$this->name;
    }

    public function getIsCustom(): bool
    {
        return $this->family === 'custom' || $this->style === 'custom';
    }

    public function getDefinition(): ?IconDefinition
    {
        return Plugin::getInstance()->icons->definition($this->name, $this->getIsCustom());
    }

    public function getLabel(): string
    {
        return $this->getDefinition()?->getLabel() ?? ucwords(str_replace('-', ' ', $this->name));
    }

    /** The code point as a character, for the rare template that wants the glyph itself. */
    public function getUnicode(): string
    {
        return $this->getDefinition()?->getUnicodeChar() ?? '';
    }

    /** Whether the catalogue has this icon in this style. Health and the field both ask. */
    public function getIsAvailable(): bool
    {
        $definition = $this->getDefinition();

        return $definition !== null && ($this->getIsCustom() || $definition->hasStyle($this->style));
    }

    /** @return string[] The web-font classes, without any render options applied. */
    public function getClasses(): array
    {
        if ($this->getIsCustom()) {
            return ['fa-custom', 'fa-'.$this->name];
        }

        $major = Plugin::getInstance()->sources->getSource()->major;

        return array_merge(
            Names::styleClasses($major, $this->family, $this->style),
            [Names::nameClass($this->name)],
        );
    }

    /** @param array<string, mixed>|RenderOptions|null $options */
    public function render(array|RenderOptions|null $options = null): HtmlString
    {
        $merged = ($this->options ?? new RenderOptions)->merge($options);

        return Plugin::getInstance()->renderer->render($this, $merged);
    }

    /** @return array<string, mixed> */
    public function forStorage(): array
    {
        $stored = [
            'name' => $this->name,
            'style' => $this->style,
            'family' => $this->family,
        ];

        if ($this->options) {
            $options = array_filter(
                $this->options->toArray(),
                static fn ($value) => $value !== null && $value !== false && $value !== [] && $value !== '',
            );

            unset($options['tag']);

            if ($options) {
                $stored['options'] = $options;
            }
        }

        return $stored;
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->forStorage() + [
            'key' => $this->getKey(),
            'label' => $this->getLabel(),
            'classes' => implode(' ', $this->getClasses()),
        ];
    }

    public function __toString(): string
    {
        try {
            return (string) $this->render();
        } catch (\Throwable $e) {
            Log::error(Plugin::LOG_PREFIX.'Could not render '.$this->getKey().': '.$e->getMessage());

            return '';
        }
    }

    /**
     * Keep the pair sane whatever was handed in.
     *
     * Brands are the interesting case: `brands` is a style *and* the only family it can belong
     * to, and half the world writes `fab fa-github` while the other half writes
     * `fa-brands fa-github`. Both land here as family and style both being `brands`, so the key
     * is stable and the cache does not hold two entries for one icon.
     */
    private function normalize(): void
    {
        $this->name = Names::normalizeName($this->name);
        $this->style = strtolower(trim($this->style)) ?: 'solid';
        $this->family = strtolower(trim($this->family)) ?: 'classic';

        if ($this->style === 'brands' || $this->family === 'brands') {
            $this->style = 'brands';
            $this->family = 'brands';
        } elseif ($this->style === 'custom' || $this->family === 'custom') {
            $this->style = 'custom';
            $this->family = 'custom';
        } elseif (! in_array($this->style, Names::STYLES, true)) {
            $this->style = 'solid';
        }

        if (! in_array($this->family, Names::FAMILIES, true)) {
            $this->family = 'classic';
        }
    }
}
