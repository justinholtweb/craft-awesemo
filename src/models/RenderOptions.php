<?php

namespace justinholtweb\awesemo\models;

use craft\base\Model;

/**
 * Everything that can be said about *how* an icon renders, in one shape.
 *
 * Twig, the Icon field, the CP preview and the sprite builder all hand the renderer one of these,
 * so an option added here works everywhere at once and there is nowhere for two spellings of the
 * same idea to grow.
 */
class RenderOptions extends Model
{
    /** `webfont`, `svg`, `sprite`, or null to take the site default. */
    public ?string $mode = null;

    /** `xs` `sm` `lg` `xl` `2xl` `2x` … `10x`, or null. */
    public ?string $size = null;

    /** Equal width for every icon — the fix for a jittery list of menu items. */
    public bool $fixedWidth = false;

    /** Mark up as a list bullet (`fa-li`). */
    public bool $listItem = false;

    /** `90`, `180`, `270`, or an arbitrary degree value. */
    public ?string $rotate = null;

    /** `horizontal`, `vertical`, `both`. */
    public ?string $flip = null;

    /** `spin`, `spin-pulse`, `beat`, `fade`, `beat-fade`, `bounce`, `shake`, `flip`. */
    public ?string $animation = null;

    /** Reverse spin direction. */
    public bool $spinReverse = false;

    public bool $border = false;

    /** `left` or `right`. */
    public ?string $pull = null;

    /** Swap which duotone layer is the opaque one. */
    public bool $swapOpacity = false;

    /** `inverse` — the class Font Awesome ships for icons on a dark background. */
    public bool $inverse = false;

    /** Extra classes, as a string or a list. */
    public string|array|null $class = null;

    /**
     * The accessible name.
     *
     * Given one, the icon becomes `role="img"` with an `aria-label` and stops being hidden.
     * Without one it is `aria-hidden="true"`, which is right for the overwhelming majority of
     * icons — they sit beside text that already says the same thing.
     */
    public ?string $label = null;

    /** A `<title>`/`title` attribute — a tooltip, which is not the same as an accessible name. */
    public ?string $title = null;

    public ?string $id = null;

    /** `i` or `span`, for web-font output. */
    public string $tag = 'i';

    /** Inline colour, applied as `color:` (web font) or `fill` (SVG). */
    public ?string $color = null;

    /** Any other HTML attributes, as `name => value`. */
    public array $attributes = [];

    public static function fromArray(array|RenderOptions|null $options): self
    {
        if ($options instanceof self) {
            return $options;
        }

        $model = new self();

        if ($options) {
            $model->apply($options);
        }

        return $model;
    }

    /** A copy with `$options` layered on top — never mutates the receiver. */
    public function merge(array|RenderOptions|null $options): self
    {
        $merged = clone $this;

        if ($options instanceof self) {
            $options = $options->toArray();
            $options = array_filter($options, static fn($value) => $value !== null && $value !== false && $value !== [] && $value !== '');
        }

        if ($options) {
            $merged->apply($options);
        }

        return $merged;
    }

    /** @param array<string, mixed> $options */
    public function apply(array $options): void
    {
        foreach ($options as $key => $value) {
            // Aliases for the spellings people reach for first.
            $key = match ($key) {
                'classes' => 'class',
                'ariaLabel', 'aria-label' => 'label',
                'fixed-width', 'fw' => 'fixedWidth',
                'spin' => 'animation',
                default => $key,
            };

            if ($key === 'animation' && is_bool($value)) {
                $value = $value ? 'spin' : null;
            }

            if ($key === 'rotate' && is_int($value)) {
                $value = (string)$value;
            }

            if (!property_exists($this, $key)) {
                // Anything unrecognised is an HTML attribute. Authors write `{ 'data-x': 1 }` far
                // more often than they write a typo, and silently dropping it is worse.
                $this->attributes[$key] = $value;
                continue;
            }

            if (is_bool($this->$key) && !is_bool($value)) {
                $value = (bool)$value;
            }

            $this->$key = $value;
        }
    }

    /** @return string[] */
    public function getExtraClasses(): array
    {
        if ($this->class === null || $this->class === '') {
            return [];
        }

        $classes = is_array($this->class) ? $this->class : preg_split('/\s+/', trim($this->class));

        return array_values(array_filter((array)$classes));
    }
}
