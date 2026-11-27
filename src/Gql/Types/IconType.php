<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Gql\Types;

use CraftCms\Cms\Gql\GqlEntityRegistry;
use CraftCms\Cms\Support\Json;
use GraphQL\Error\UserError;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use JustinHoltWeb\Awesemo\Models\Icon;
use JustinHoltWeb\Awesemo\Models\Settings;
use JustinHoltWeb\Awesemo\Plugin;
use JustinHoltWeb\Awesemo\Services\Renderer;

/**
 * An Icon or Icons field value, as GraphQL sees it.
 *
 * A headless front end wants one of three things from an icon, and which one depends on how it
 * draws: the classes, when it loads Font Awesome's stylesheet itself; the path data, when it
 * builds its own `<svg>` component; or finished markup, when it just wants to drop the icon in.
 * All three are here, and the expensive ones — path data, rendering — only run when a query
 * selects them.
 *
 * Every piece of markup comes out of {@see Renderer}, the same
 * place `{{ entry.icon }}` gets it, so a query and a template can never disagree about what an
 * icon looks like.
 */
class IconType
{
    public const NAME = 'AwesemoIcon';

    /** What `svg(format:)` accepts. */
    public const SVG_FORMATS = ['markup', 'inner'];

    public static function getName(): string
    {
        return GqlEntityRegistry::prefixTypeName(self::NAME);
    }

    public static function getType(): Type
    {
        return GqlEntityRegistry::getOrCreate(self::getName(), static fn (): ObjectType => new ObjectType([
            'name' => self::getName(),
            'description' => 'A Font Awesome (or custom) icon chosen in an Awesemo field.',
            'fields' => static fn (): array => self::fields(),
        ]));
    }

    /** @return array<string, array<string, mixed>> */
    private static function fields(): array
    {
        // The options every rendering field takes. Deliberately the presentational ones only:
        // anything else a template can pass is an arbitrary HTML attribute, which is a template's
        // business and not something to open up to every API client.
        $renderArgs = [
            'label' => [
                'type' => Type::string(),
                'description' => 'An accessible name. Without one the icon is `aria-hidden`.',
            ],
            'title' => [
                'type' => Type::string(),
                'description' => 'A tooltip.',
            ],
            'class' => [
                'type' => Type::string(),
                'description' => 'Extra classes, space-separated.',
            ],
        ];

        return [
            'name' => [
                'type' => Type::nonNull(Type::string()),
                'description' => 'The icon’s name, e.g. `user`.',
                'resolve' => static fn (Icon $icon): string => $icon->name,
            ],
            'style' => [
                'type' => Type::nonNull(Type::string()),
                'description' => '`solid`, `regular`, `light`, `thin`, `duotone`, `brands` or `custom`.',
                'resolve' => static fn (Icon $icon): string => $icon->style,
            ],
            'family' => [
                'type' => Type::nonNull(Type::string()),
                'description' => '`classic`, `sharp`, `duotone`, `brands` or `custom`.',
                'resolve' => static fn (Icon $icon): string => $icon->family,
            ],
            'key' => [
                'type' => Type::nonNull(Type::string()),
                'description' => 'Style and name together, e.g. `solid:user` — the value `awesemoIcon()` takes.',
                'resolve' => static fn (Icon $icon): string => $icon->getKey(),
            ],
            'label' => [
                'type' => Type::nonNull(Type::string()),
                'description' => 'The human name from the catalogue, e.g. `User`.',
                'resolve' => static fn (Icon $icon): string => $icon->getLabel(),
            ],
            'custom' => [
                'type' => Type::nonNull(Type::boolean()),
                'description' => 'Whether this is an icon uploaded to the site rather than one from Font Awesome.',
                'resolve' => static fn (Icon $icon): bool => $icon->getIsCustom(),
            ],
            'available' => [
                'type' => Type::nonNull(Type::boolean()),
                'description' => 'Whether the installed version has this icon in this style.',
                'resolve' => static fn (Icon $icon): bool => $icon->getIsAvailable(),
            ],
            'styles' => [
                'type' => Type::nonNull(Type::listOf(Type::nonNull(Type::string()))),
                'description' => 'Every style the installed version has this icon in.',
                'resolve' => static fn (Icon $icon): array => $icon->getIsCustom()
                    ? ['custom']
                    : array_values($icon->getDefinition()->styles ?? []),
            ],
            'categories' => [
                'type' => Type::nonNull(Type::listOf(Type::nonNull(Type::string()))),
                'description' => 'Font Awesome’s categories for this icon.',
                'resolve' => static fn (Icon $icon): array => array_values($icon->getDefinition()->categories ?? []),
            ],
            'classes' => [
                'type' => Type::nonNull(Type::string()),
                'description' => 'The web-font classes for the installed version, e.g. `fa-solid fa-user`.',
                'resolve' => static fn (Icon $icon): string => implode(' ', $icon->getClasses()),
            ],
            'unicode' => [
                'type' => Type::string(),
                'description' => 'The code point in hex, e.g. `f007`, for CSS `content`. Null for custom icons.',
                'resolve' => static fn (Icon $icon): ?string => $icon->getDefinition()?->unicode ?: null,
            ],
            'glyph' => [
                'type' => Type::string(),
                'description' => 'The code point as a character.',
                'resolve' => static fn (Icon $icon): ?string => $icon->getUnicode() ?: null,
            ],
            'options' => [
                'type' => Type::string(),
                'description' => 'The size, animation and other options the author set on this value, as JSON. Null when there are none.',
                'resolve' => static function (Icon $icon): ?string {
                    $options = $icon->forStorage()['options'] ?? null;

                    return $options ? Json::encode($options) : null;
                },
            ],
            'viewBox' => [
                'type' => Type::string(),
                'description' => 'The SVG viewBox, e.g. `0 0 448 512`. Null when there is no path data.',
                'resolve' => static function (Icon $icon): ?string {
                    $symbol = Plugin::getInstance()->svg->symbolFor($icon);

                    return $symbol === null ? null : '0 0 '.$symbol['width'].' '.$symbol['height'];
                },
            ],
            'paths' => [
                'type' => Type::listOf(Type::nonNull(Type::string())),
                'description' => 'SVG path data: one path, or two for duotone (secondary, then primary). Null for custom icons and when there is no path data.',
                'resolve' => static function (Icon $icon): ?array {
                    if ($icon->getIsCustom()) {
                        return null;
                    }

                    $path = Plugin::getInstance()->svg->pathFor($icon);

                    if ($path === null) {
                        return null;
                    }

                    return is_array($path[2])
                        ? array_map('strval', $path[2])
                        : [(string) $path[2]];
                },
            ],
            'svg' => [
                'type' => Type::string(),
                'description' => 'The icon as SVG — a complete `<svg>` element (`format: "markup"`), or just what goes inside one (`format: "inner"`). Null when there is no path data.',
                'args' => [
                    'format' => [
                        'type' => Type::string(),
                        'defaultValue' => 'markup',
                        'description' => '`markup` or `inner`.',
                    ],
                ] + $renderArgs,
                'resolve' => static function (Icon $icon, array $args): ?string {
                    $format = $args['format'] ?? 'markup';

                    if (! in_array($format, self::SVG_FORMATS, true)) {
                        throw new UserError('format must be one of: '.implode(', ', self::SVG_FORMATS).'.');
                    }

                    $plugin = Plugin::getInstance();
                    $symbol = $plugin->svg->symbolFor($icon);

                    if ($symbol === null) {
                        return null;
                    }

                    if ($format === 'inner') {
                        return $symbol['inner'];
                    }

                    return (string) $icon->render(['mode' => Settings::MODE_SVG] + self::renderOptions($args));
                },
            ],
            'html' => [
                'type' => Type::string(),
                'description' => 'The icon rendered exactly as `{{ entry.icon }}` would render it, with the author’s options applied.',
                'args' => [
                    'mode' => [
                        'type' => Type::string(),
                        'description' => '`webfont`, `svg` or `sprite`. Defaults to the site’s render mode.',
                    ],
                    'size' => [
                        'type' => Type::string(),
                        'description' => '`xs`, `sm`, `lg`, `xl`, `2xl`, `2x` … `10x`.',
                    ],
                    'fixedWidth' => [
                        'type' => Type::boolean(),
                    ],
                    'animation' => [
                        'type' => Type::string(),
                        'description' => '`spin`, `spin-pulse`, `beat`, `fade`, `beat-fade`, `bounce`, `shake` or `flip`.',
                    ],
                ] + $renderArgs,
                'resolve' => static function (Icon $icon, array $args): string {
                    $mode = $args['mode'] ?? null;
                    $modes = [Settings::MODE_WEBFONT, Settings::MODE_SVG, Settings::MODE_SPRITE];

                    if ($mode !== null && ! in_array($mode, $modes, true)) {
                        throw new UserError('mode must be one of: '.implode(', ', $modes).'.');
                    }

                    return (string) $icon->render(self::renderOptions($args));
                },
            ],
        ];
    }

    /**
     * GraphQL args → render options, taking only what was actually passed.
     *
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private static function renderOptions(array $args): array
    {
        $options = [];

        foreach (['mode', 'size', 'animation', 'label', 'title', 'class'] as $name) {
            if (isset($args[$name]) && $args[$name] !== '') {
                $options[$name] = (string) $args[$name];
            }
        }

        if (isset($args['fixedWidth'])) {
            $options['fixedWidth'] = (bool) $args['fixedWidth'];
        }

        return $options;
    }
}
