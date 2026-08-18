<?php

namespace justinholtweb\awesemo\richtext;

use craft\htmlfield\events\ModifyPurifierConfigEvent;
use craft\htmlfield\HtmlField;
use yii\base\Event;

/**
 * Keeps an inserted icon intact through HTML Purifier.
 *
 * The classes were never at risk — `class` is allowed everywhere — but `data-awesemo`,
 * `aria-hidden` and `role` are not, and without them a saved icon comes back as a bare `<i>` that
 * the editor can no longer recognise and a screen reader announces as an image with no name.
 *
 * Registered against `HtmlField` rather than against CKEditor's and Redactor's field classes
 * separately: Yii matches class-level handlers up the inheritance chain, so one handler covers
 * both, and any other `craftcms/html-field` field that ever ships.
 */
class PurifierSupport
{
    public function register(): void
    {
        if (!class_exists(HtmlField::class)) {
            return;
        }

        Event::on(HtmlField::class, 'modifyPurifierConfig', function(ModifyPurifierConfigEvent $event) {
            $definition = $event->config?->getDefinition('HTML', true);

            if (!$definition) {
                return;
            }

            // `em` because Redactor renames `<i>` to it, `svg` for sites that store rendered
            // SVG markup in rich text rather than classes.
            foreach (['i', 'span', 'em', 'svg'] as $element) {
                /** @phpstan-ignore-next-line */
                $definition->addAttribute($element, 'data-awesemo', 'Text');
                /** @phpstan-ignore-next-line */
                $definition->addAttribute($element, 'aria-hidden', 'Text');
                /** @phpstan-ignore-next-line */
                $definition->addAttribute($element, 'aria-label', 'Text');
                /** @phpstan-ignore-next-line */
                $definition->addAttribute($element, 'role', 'Text');
            }
        });
    }
}
