<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Gql\Queries;

use CraftCms\Cms\Gql\GqlHelper;
use CraftCms\Cms\Gql\Queries\Query;
use GraphQL\Error\UserError;
use GraphQL\Type\Definition\Type;
use JustinHoltWeb\Awesemo\Gql\Types\DeliveryType;
use JustinHoltWeb\Awesemo\Gql\Types\IconType;
use JustinHoltWeb\Awesemo\Helpers\Presenter;
use JustinHoltWeb\Awesemo\Models\IconDefinition;
use JustinHoltWeb\Awesemo\Plugin;
use Override;

/**
 * Catalogue queries: look an icon up by name, search the catalogue, and ask how Font Awesome is
 * delivered — for icons that come from somewhere other than an Icon field (a navigation config,
 * a design token, a CMS-driven label), and for front ends that need to load the right version.
 *
 * Behind the `awesemoIcons:read` scope. Nothing here is private — it is Font Awesome's public
 * metadata plus the site's uploaded icons, which the site renders on its pages anyway — so the
 * scope can be given to the public schema.
 */
final class AwesemoQueries extends Query
{
    public const string SCOPE = 'awesemoIcons';

    /** @return array<string, array<string, mixed>> */
    #[Override]
    public static function getQueries(bool $checkToken = true): array
    {
        if ($checkToken && ! GqlHelper::canSchema(self::SCOPE, 'read')) {
            return [];
        }

        return [
            'awesemoIcon' => [
                'type' => IconType::getType(),
                'description' => 'One icon, resolved the way `awesemo()` resolves it in a template — any spelling, legacy names included. Null when nothing matches.',
                'args' => [
                    'icon' => [
                        'type' => Type::nonNull(Type::string()),
                        'description' => '`user`, `solid:user`, `fa-solid fa-user`, `fab fa-github`, `fa fa-thumbs-o-up`…',
                    ],
                ],
                'resolve' => static function ($root, array $args) {
                    $icon = trim((string) $args['icon']);

                    if ($icon === '' || strlen($icon) > 200) {
                        throw new UserError('icon must be between 1 and 200 characters.');
                    }

                    return Plugin::getInstance()->icons->resolve($icon, false);
                },
            ],
            'awesemoIcons' => [
                'type' => Type::nonNull(Type::listOf(Type::nonNull(IconType::getType()))),
                'description' => 'Searches the installed Font Awesome version and the site’s uploaded icons, ranked as the control panel picker ranks them. Each icon is in its preferred style.',
                'args' => [
                    'search' => [
                        'type' => Type::string(),
                        'description' => 'A name, a word from the label, or a concept. Omit to browse.',
                    ],
                    'style' => [
                        'type' => Type::string(),
                        'description' => 'Only icons in this style. `custom` lists uploaded icons only.',
                    ],
                    'category' => [
                        'type' => Type::string(),
                        'description' => 'Only icons in this Font Awesome category.',
                    ],
                    'limit' => [
                        'type' => Type::int(),
                        'defaultValue' => 24,
                        'description' => '1–100.',
                    ],
                    'offset' => [
                        'type' => Type::int(),
                        'defaultValue' => 0,
                    ],
                ],
                'resolve' => static function ($root, array $args): array {
                    $plugin = Plugin::getInstance();
                    $limit = (int) ($args['limit'] ?? 24);
                    $offset = (int) ($args['offset'] ?? 0);

                    if ($limit < 1 || $limit > 100) {
                        throw new UserError('limit must be between 1 and 100.');
                    }

                    if ($offset < 0) {
                        throw new UserError('offset cannot be negative.');
                    }

                    $style = isset($args['style']) && $args['style'] !== '' ? (string) $args['style'] : null;
                    $filters = array_filter([
                        'style' => $style,
                        'category' => isset($args['category']) && $args['category'] !== '' ? (string) $args['category'] : null,
                    ]);

                    $results = $plugin->icons->search((string) ($args['search'] ?? ''), $filters, $limit, $offset);
                    $preferred = $style !== null && $style !== 'custom' ? $style : $plugin->getSettings()->defaultStyle;
                    $icons = [];

                    foreach ($results['icons'] as $definition) {
                        /** @var IconDefinition $definition */
                        $key = Presenter::definition($definition, $preferred)['key'];
                        $icon = $plugin->icons->resolve($key, false);

                        if ($icon !== null) {
                            $icons[] = $icon;
                        }
                    }

                    return $icons;
                },
            ],
            'awesemoDelivery' => [
                'type' => Type::nonNull(DeliveryType::getType()),
                'description' => 'Which Font Awesome the site is on, and the stylesheets or kit script a page needs to load to draw its icons.',
                'resolve' => static fn (): array => Presenter::delivery(),
            ],
        ];
    }
}
