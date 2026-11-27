<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Helpers;

use JustinHoltWeb\Awesemo\Models\Icon;
use JustinHoltWeb\Awesemo\Models\IconDefinition;
use JustinHoltWeb\Awesemo\Models\Settings;
use JustinHoltWeb\Awesemo\Plugin;

/**
 * Icons as plain arrays, for the readers that are not a template: MCP tools and the GraphQL
 * catalogue queries.
 *
 * One shape for both, so an agent and a headless front end describe an icon the same way, and
 * the keys line up with what an Icon field stores (`name`, `style`, `family`) so a value read
 * from one place can be written straight back through another.
 */
class Presenter
{
    /**
     * A catalogue entry: what the icon is and which styles it comes in.
     *
     * @return array<string, mixed>
     */
    public static function definition(IconDefinition $definition, string $preferredStyle = 'solid'): array
    {
        $custom = $definition->custom;
        $style = $custom ? 'custom' : $definition->preferredStyle($preferredStyle);

        return [
            'name' => $definition->name,
            'label' => $definition->getLabel(),
            'custom' => $custom,
            'styles' => $custom ? ['custom'] : array_values($definition->styles),
            'key' => $style.':'.$definition->name,
            'categories' => array_values($definition->categories),
            'unicode' => $definition->unicode !== '' ? $definition->unicode : null,
        ];
    }

    /**
     * One resolved icon, with the three ways to put it in content.
     *
     * @return array<string, mixed>
     */
    public static function icon(Icon $icon): array
    {
        $definition = $icon->getDefinition();
        $key = $icon->getKey();

        return [
            'name' => $icon->name,
            'style' => $icon->style,
            'family' => $icon->family,
            'key' => $key,
            'label' => $icon->getLabel(),
            'custom' => $icon->getIsCustom(),
            'available' => $icon->getIsAvailable(),
            'classes' => implode(' ', $icon->getClasses()),
            'unicode' => ($definition->unicode ?? '') !== '' ? $definition->unicode : null,
            'styles' => $icon->getIsCustom() ? ['custom'] : array_values($definition->styles ?? []),
            'categories' => array_values($definition->categories ?? []),
            'fieldValue' => ['name' => $icon->name, 'style' => $icon->style, 'family' => $icon->family],
            'twig' => "{{ awesemo('".$key."') }}",
            'richText' => self::richTextHtml($icon),
        ];
    }

    /**
     * Exactly what the CKEditor button inserts, so content an agent writes is indistinguishable
     * from content an author picked — `|awesemoIcons` upgrades both the same way.
     */
    public static function richTextHtml(Icon $icon): string
    {
        return sprintf(
            '<i class="%s" data-awesemo="%s" aria-hidden="true"></i>',
            htmlspecialchars(implode(' ', $icon->getClasses()), ENT_QUOTES),
            htmlspecialchars($icon->getKey(), ENT_QUOTES),
        );
    }

    /**
     * Where Font Awesome is coming from, and what a page needs to load to draw it.
     *
     * @return array<string, mixed>
     */
    public static function delivery(): array
    {
        $plugin = Plugin::getInstance();
        $settings = $plugin->getSettings();
        $source = $plugin->sources->getSource();
        $info = $plugin->catalog->info();

        return [
            'source' => $source->type,
            'requestedVersion' => $settings->version,
            'version' => ($info['version'] ?? '') !== '' ? $info['version'] : ($source->version !== '' ? $source->version : null),
            'major' => $source->major,
            'mode' => $settings->mode,
            'delivery' => $settings->delivery,
            'cssUrls' => array_values($source->cssUrls),
            'jsUrls' => array_values($source->jsUrls),
            'spriteUrl' => $settings->mode === Settings::MODE_SPRITE && $settings->spriteRoute
                ? $plugin->svg->getSpriteUrl()
                : null,
        ];
    }
}
