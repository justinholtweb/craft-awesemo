<?php

namespace justinholtweb\awesemo\gql\types;

use craft\gql\GqlEntityRegistry;
use craft\helpers\Json;
use GraphQL\Type\Definition\InputObjectType;
use GraphQL\Type\Definition\Type;
use justinholtweb\awesemo\models\Icon;
use justinholtweb\awesemo\models\RenderOptions;
use justinholtweb\awesemo\Plugin;

/**
 * An Icon or Icons field value, as a GraphQL mutation or an MCP `elements_update` writes it.
 *
 * Craft's MCP server reads a field's input schema from this type when the field has no schema of
 * its own, so this one definition is what lets both GraphQL and an agent set an icon. The keys
 * are the ones `AwesemoIcon` and the field's storage use, so a value read from either can be
 * written straight back.
 *
 * `name` takes any spelling a template does, legacy names included: the normaliser resolves it
 * the same way `awesemo()` would and stores the result, so `fa fa-thumbs-o-up` is saved as
 * `regular:thumbs-up`. A name that resolves to nothing is kept as written, for the field's
 * validation to report — never silently dropped.
 */
class IconInputType
{
    public const NAME = 'AwesemoIconInput';

    public static function getName(): string
    {
        return GqlEntityRegistry::prefixTypeName(self::NAME);
    }

    public static function getType(): InputObjectType
    {
        /** @var InputObjectType */
        return GqlEntityRegistry::getOrCreate(self::getName(), static fn(): InputObjectType => new InputObjectType([
            'name' => self::getName(),
            'description' => 'An icon for an Awesemo Icon or Icons field.',
            'fields' => [
                'name' => [
                    'type' => Type::nonNull(Type::string()),
                    'description' => 'The icon, in any spelling a template accepts: `user`, `solid:user`, `fa-solid fa-user`, or a Font Awesome 4/5 name such as `fa fa-thumbs-o-up`.',
                ],
                'style' => [
                    'type' => Type::string(),
                    'description' => '`solid`, `regular`, `light`, `thin`, `duotone`, `brands` or `custom`. Omit to use the style in `name`, or the site’s default.',
                ],
                'family' => [
                    'type' => Type::string(),
                    'description' => '`classic`, `sharp`, `duotone`, `brands` or `custom`. Omit for the site’s default.',
                ],
                'options' => [
                    'type' => Type::string(),
                    'description' => 'Render options as JSON, as `AwesemoIcon.options` returns them, e.g. `{"size":"2x","fixedWidth":true}`. Presentational options only (size, fixedWidth, animation, rotate, flip, pull, border, inverse, label, title, class, color); anything else is dropped.',
                ],
            ],
            'normalizeValue' => [self::class, 'normalize'],
        ]));
    }

    /**
     * Input → the array the field stores.
     *
     * @param mixed $value
     * @return mixed
     */
    public static function normalize(mixed $value): mixed
    {
        if (!is_array($value) || !isset($value['name']) || !is_string($value['name'])) {
            return $value;
        }

        $options = $value['options'] ?? null;

        if (is_string($options)) {
            $options = Json::decodeIfJson($options);
        }

        // A style or family given separately overrides whatever the name spelled, which is the
        // same precedence the field's own JSON has.
        $requested = trim($value['name']);
        $style = isset($value['style']) && is_string($value['style']) && $value['style'] !== '' ? strtolower($value['style']) : null;
        $family = isset($value['family']) && is_string($value['family']) && $value['family'] !== '' ? strtolower($value['family']) : null;

        if ($style !== null || $family !== null) {
            $parsed = Icon::fromValue($requested);
            $requested = $parsed === null ? $requested : [
                'name' => $parsed->name,
                'style' => $style ?? $parsed->style,
                'family' => $family ?? ($style === 'brands' ? 'brands' : $parsed->family),
            ];
        }

        $icon = Plugin::getInstance()->icons->resolve($requested, false);

        if ($icon === null) {
            // Unresolvable: keep what was written, so validation can name it.
            return array_filter([
                'name' => is_array($requested) ? $requested['name'] : $value['name'],
                'style' => $style,
                'family' => $family,
                'options' => is_array($options) ? (RenderOptions::sanitizeStored($options) ?: null) : null,
            ], static fn($v) => $v !== null);
        }

        $stored = $icon->forStorage();
        unset($stored['options']);
        // Content, not code: the same presentational allowlist every stored value gets.
        $options = is_array($options) ? RenderOptions::sanitizeStored($options) : [];

        if ($options !== []) {
            $stored['options'] = $options;
        }

        return $stored;
    }
}
