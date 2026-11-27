<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Helpers;

use JustinHoltWeb\Awesemo\Fields\IconField;
use JustinHoltWeb\Awesemo\Fields\IconsField;

/**
 * Awesemo 5's class names that Craft stores, mapped to Awesemo 6's.
 *
 * Awesemo 5 stored only its two field types (`fields.type` and `fields.<uid>.type` in project
 * config). Icon values are plain JSON with no class names in them. A class name is a whole stored
 * value, so values are replaced only on an exact match.
 */
final class LegacyClassMap
{
    public const array MAP = [
        'justinholtweb\\awesemo\\fields\\IconField' => IconField::class,
        'justinholtweb\\awesemo\\fields\\IconsField' => IconsField::class,
    ];

    public static function className(string $value): string
    {
        return self::MAP[$value] ?? $value;
    }

    /**
     * Replaces Awesemo 5 class names anywhere in a stored value: plain strings, array keys and
     * nested arrays (project config, including its `__assoc__` pairs).
     */
    public static function replace(mixed $value): mixed
    {
        if (is_string($value)) {
            return self::MAP[$value] ?? $value;
        }

        if (! is_array($value)) {
            return $value;
        }

        $updated = [];

        foreach ($value as $key => $item) {
            $updated[is_string($key) ? self::className($key) : $key] = self::replace($item);
        }

        return $updated;
    }
}
