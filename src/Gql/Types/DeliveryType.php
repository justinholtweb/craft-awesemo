<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Gql\Types;

use CraftCms\Cms\Gql\GqlEntityRegistry;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;

/**
 * Which Font Awesome the site is on, and what a page has to load to draw it.
 *
 * A headless front end does not get Awesemo's `<link>` tags, so without this it has to hard-code
 * a version that the CMS can change underneath it. With it, the front end follows the setting.
 */
class DeliveryType
{
    public const NAME = 'AwesemoDelivery';

    public static function getName(): string
    {
        return GqlEntityRegistry::prefixTypeName(self::NAME);
    }

    public static function getType(): Type
    {
        return GqlEntityRegistry::getOrCreate(self::getName(), static fn (): ObjectType => new ObjectType([
            'name' => self::getName(),
            'description' => 'How this site delivers Font Awesome.',
            'fields' => static fn (): array => [
                'source' => [
                    'type' => Type::nonNull(Type::string()),
                    'description' => '`cdn`, `kit`, `local`, or `none` when the site loads Font Awesome itself.',
                ],
                'requestedVersion' => [
                    'type' => Type::nonNull(Type::string()),
                    'description' => 'The version in settings: `6`, `6.7`, `latest`.',
                ],
                'version' => [
                    'type' => Type::string(),
                    'description' => 'The version actually installed, e.g. `6.7.2`.',
                ],
                'major' => [
                    'type' => Type::nonNull(Type::int()),
                    'description' => 'The major version, which decides how class names are spelled.',
                ],
                'mode' => [
                    'type' => Type::nonNull(Type::string()),
                    'description' => 'The site’s render mode: `webfont`, `svg` or `sprite`.',
                ],
                'cssUrls' => [
                    'type' => Type::nonNull(Type::listOf(Type::nonNull(Type::string()))),
                    'description' => 'Stylesheets to load, in order. Empty for a kit (see `jsUrls`) or `none`.',
                ],
                'jsUrls' => [
                    'type' => Type::nonNull(Type::listOf(Type::nonNull(Type::string()))),
                    'description' => 'Scripts to load: a kit’s script.',
                ],
                'spriteUrl' => [
                    'type' => Type::string(),
                    'description' => 'The subset sprite, in sprite mode.',
                ],
            ],
        ]));
    }
}
