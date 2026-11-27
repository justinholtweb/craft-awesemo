<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Models;

/**
 * Everything that can be said about *how* an icon renders, in one shape.
 *
 * Twig, the Icon field, the CP preview and the sprite builder all hand the renderer one of these,
 * so an option added here works everywhere at once and there is nowhere for two spellings of the
 * same idea to grow.
 */
class RenderOptions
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

    /**
     * Extra classes, as a string or a list.
     *
     * @var string|list<string>|null
     */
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

    /**
     * Any other HTML attributes, as `name => value`. Keys are not guaranteed to be strings: a
     * template can hand over a list, and the renderer drops anything that is not a name.
     *
     * @var array<array-key, mixed>
     */
    public array $attributes = [];

    public const array SIZES = ['2xs', 'xs', 'sm', 'lg', 'xl', '2xl', '1x', '2x', '3x', '4x', '5x', '6x', '7x', '8x', '9x', '10x'];

    public const array ANIMATIONS = ['spin', 'spin-pulse', 'beat', 'fade', 'beat-fade', 'bounce', 'shake', 'flip'];

    public const array FLIPS = ['horizontal', 'vertical', 'both'];

    public const array PULLS = ['left', 'right'];

    public const array MODES = ['webfont', 'svg', 'sprite'];

    public const array TAGS = ['i', 'span'];

    /**
     * Options as a *stored value* may carry them — a field's JSON, a GraphQL or MCP write, an
     * import — reduced to the presentational ones, each checked.
     *
     * Template options are code and can say anything (`{ 'data-x': 1 }` becomes an attribute).
     * Stored options are content, written by authors, API clients and agents, so they get no
     * attributes, no element name, no id, and nothing free-form inside a `style`. Applied when a
     * value is *read* as well as written, so a row saved before this existed is safe too.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public static function sanitizeStored(array $options): array
    {
        $clean = [];

        foreach ($options as $key => $value) {
            $key = match ($key) {
                'classes' => 'class',
                'ariaLabel', 'aria-label' => 'label',
                'fixed-width', 'fw' => 'fixedWidth',
                'spin' => 'animation',
                default => $key,
            };

            $clean[$key] = match ($key) {
                'fixedWidth', 'listItem', 'spinReverse', 'border', 'swapOpacity', 'inverse' => (bool) $value,
                'size' => self::oneOf($value, self::SIZES),
                'animation' => $value === true ? 'spin' : self::oneOf($value, self::ANIMATIONS),
                'flip' => self::oneOf($value, self::FLIPS),
                'pull' => self::oneOf($value, self::PULLS),
                'mode' => self::oneOf($value, self::MODES),
                'rotate' => is_numeric($value) && abs((float) $value) <= 360 ? (string) (0 + $value) : null,
                'label', 'title' => is_scalar($value) && $value !== '' ? mb_substr((string) $value, 0, 200) : null,
                'color' => is_string($value) && preg_match('/^(#[0-9a-f]{3,8}|[a-z]{3,20})$/i', $value) ? $value : null,
                'class' => self::safeClasses($value),
                default => null,
            };

            if ($clean[$key] === null || $clean[$key] === []) {
                unset($clean[$key]);
            }
        }

        return $clean;
    }

    /** @param list<string> $allowed */
    private static function oneOf(mixed $value, array $allowed): ?string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : null;
    }

    /** @return string[]|null */
    private static function safeClasses(mixed $value): ?array
    {
        $classes = is_array($value) ? $value : preg_split('/\s+/', trim((string) (is_scalar($value) ? $value : '')));
        $classes = array_values(array_filter(
            (array) $classes,
            static fn ($class) => is_string($class) && preg_match('/^[A-Za-z_][A-Za-z0-9_-]{0,63}$/', $class),
        ));

        return $classes ? array_slice($classes, 0, 10) : null;
    }

    /** @return array<string, mixed> Every option, by name. */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /** @param array<string, mixed>|RenderOptions|null $options */
    public static function fromArray(array|RenderOptions|null $options): self
    {
        if ($options instanceof self) {
            return $options;
        }

        $model = new self;

        if ($options) {
            $model->apply($options);
        }

        return $model;
    }

    /**
     * A copy with `$options` layered on top — never mutates the receiver.
     *
     * @param  array<string, mixed>|RenderOptions|null  $options
     */
    public function merge(array|RenderOptions|null $options): self
    {
        $merged = clone $this;

        if ($options instanceof self) {
            $options = $options->toArray();
            $options = array_filter($options, static fn ($value) => $value !== null && $value !== false && $value !== [] && $value !== '');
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
                $value = (string) $value;
            }

            if (! property_exists($this, $key)) {
                // Anything unrecognised is an HTML attribute. Authors write `{ 'data-x': 1 }` far
                // more often than they write a typo, and silently dropping it is worse.
                $this->attributes[$key] = $value;

                continue;
            }

            if (is_bool($this->$key) && ! is_bool($value)) {
                $value = (bool) $value;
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

        return array_values(array_filter((array) $classes));
    }
}
