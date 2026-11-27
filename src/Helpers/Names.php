<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Helpers;

use JustinHoltWeb\Awesemo\Services\Icons;

/**
 * Font Awesome names, in every spelling anyone has ever written them.
 *
 * Four majors of Font Awesome have four ways of saying "the solid user icon", and authors
 * copy-paste from all of them — from the docs, from an old theme, from Stack Overflow. All of it
 * arrives here and leaves as `['family' => 'classic', 'style' => 'solid', 'name' => 'user']`.
 *
 * Purely syntactic: nothing here knows which icons exist. {@see Icons}
 * does the part that needs the catalogue — aliases, shims, defaults, availability.
 */
class Names
{
    /** Short style tokens, as used from v5 on. */
    public const STYLE_TOKENS = [
        'fas' => ['classic', 'solid'],
        'far' => ['classic', 'regular'],
        'fal' => ['classic', 'light'],
        'fat' => ['classic', 'thin'],
        'fad' => ['duotone', 'solid'],
        'fab' => ['brands', 'brands'],
        'fass' => ['sharp', 'solid'],
        'fasr' => ['sharp', 'regular'],
        'fasl' => ['sharp', 'light'],
        'fast' => ['sharp', 'thin'],
        'fadr' => ['duotone', 'regular'],
        'fadl' => ['duotone', 'light'],
        'fadt' => ['duotone', 'thin'],
        'fasds' => ['sharp-duotone', 'solid'],
        'fasdr' => ['sharp-duotone', 'regular'],
        'fasdl' => ['sharp-duotone', 'light'],
        'fasdt' => ['sharp-duotone', 'thin'],
    ];

    /** Long style tokens, as used from v6 on. */
    public const STYLES = ['solid', 'regular', 'light', 'thin', 'duotone', 'brands', 'custom'];

    /** Long family tokens. */
    public const FAMILIES = ['classic', 'sharp', 'duotone', 'sharp-duotone', 'brands', 'custom'];

    /**
     * Split any of these into family, style and name:
     *
     *     user · fa-user · fa fa-user · fas fa-user · fa-solid fa-user
     *     fa-sharp fa-regular fa-bell · fab fa-github · solid:user · sharp-solid:bell
     *
     * `style` comes back null when the input did not say — `fa fa-user` and a bare `user` both
     * mean "whatever style this site prefers", which is a decision for the caller and not for a
     * string parser.
     *
     * @return array{family: ?string, style: ?string, name: string}
     */
    public static function parse(string $input): array
    {
        $input = trim($input);

        if ($input === '') {
            return ['family' => null, 'style' => null, 'name' => ''];
        }

        // `style:name` and `family-style:name`
        if (str_contains($input, ':')) {
            [$prefix, $name] = array_pad(explode(':', $input, 2), 2, '');
            $prefix = trim($prefix);
            $name = self::normalizeName($name);

            if ($name !== '') {
                return self::fromPrefix($prefix) + ['name' => $name];
            }
        }

        $family = null;
        $style = null;
        $name = '';

        foreach (preg_split('/[\s.]+/', $input) as $token) {
            $token = strtolower(trim($token));

            if ($token === '' || $token === 'fa') {
                // The bare `fa` of v4 (and the v6 alias for solid) carries no style information
                // worth trusting — v4 markup uses it for every icon in the set.
                continue;
            }

            if (isset(self::STYLE_TOKENS[$token])) {
                [$family, $style] = self::STYLE_TOKENS[$token];

                continue;
            }

            $bare = str_starts_with($token, 'fa-') ? substr($token, 3) : $token;

            if (in_array($bare, self::STYLES, true) && str_starts_with($token, 'fa-')) {
                $style = $bare;

                if ($bare === 'brands') {
                    $family = 'brands';
                } elseif ($bare === 'duotone') {
                    // `fa-duotone` is both a family and (historically) a style. As a lone token it
                    // means the duotone family's solid weight.
                    $family = 'duotone';
                    $style = 'solid';
                }

                continue;
            }

            if (in_array($bare, self::FAMILIES, true) && str_starts_with($token, 'fa-')) {
                $family = $bare;

                continue;
            }

            // Modifier classes an author may have pasted along with the name.
            if (self::isModifier($bare)) {
                continue;
            }

            if ($name === '') {
                $name = $bare;
            }
        }

        return ['family' => $family, 'style' => $style, 'name' => self::normalizeName($name)];
    }

    /** @return array{family: ?string, style: ?string} */
    public static function fromPrefix(string $prefix): array
    {
        $prefix = strtolower(trim($prefix));

        if ($prefix === '') {
            return ['family' => null, 'style' => null];
        }

        if (isset(self::STYLE_TOKENS[$prefix])) {
            [$family, $style] = self::STYLE_TOKENS[$prefix];

            return ['family' => $family, 'style' => $style];
        }

        if (in_array($prefix, self::STYLES, true)) {
            return match ($prefix) {
                'brands' => ['family' => 'brands', 'style' => 'brands'],
                'custom' => ['family' => 'custom', 'style' => 'custom'],
                'duotone' => ['family' => 'duotone', 'style' => 'solid'],
                default => ['family' => 'classic', 'style' => $prefix],
            };
        }

        // `sharp-solid`, `sharp-duotone-regular`, …
        foreach (self::STYLES as $style) {
            if (str_ends_with($prefix, '-'.$style)) {
                $family = substr($prefix, 0, -strlen($style) - 1);

                if (in_array($family, self::FAMILIES, true)) {
                    return ['family' => $family, 'style' => $style];
                }
            }
        }

        if (in_array($prefix, self::FAMILIES, true)) {
            return ['family' => $prefix, 'style' => null];
        }

        return ['family' => null, 'style' => null];
    }

    /** Strip a `fa-` prefix and anything that is not a name character. */
    public static function normalizeName(string $name): string
    {
        $name = strtolower(trim($name));
        $name = preg_replace('/[^a-z0-9_-]/', '', $name) ?? '';

        if (str_starts_with($name, 'fa-')) {
            $name = substr($name, 3);
        }

        return trim($name, '-');
    }

    /**
     * The class-name spelling for a given major version.
     *
     * v4 has one style and spells it `fa`; v5 spells styles `fas`/`far`/`fab`; v6 and v7 spell
     * them `fa-solid` and add family classes. Getting this wrong is the classic "why is
     * everything a blank rectangle" bug, so it lives in one function.
     *
     * @return string[]
     */
    public static function styleClasses(int $major, string $family, string $style): array
    {
        if ($major <= 4) {
            return ['fa'];
        }

        if ($major === 5) {
            $short = array_search([$family === 'sharp' ? 'classic' : $family, $style], self::STYLE_TOKENS, true);

            return [is_string($short) ? $short : 'fas'];
        }

        $classes = [];

        if ($family !== 'classic' && $family !== 'brands' && $family !== '') {
            $classes[] = 'fa-'.$family;
        }

        $classes[] = 'fa-'.($style === '' ? 'solid' : $style);

        return $classes;
    }

    /** The `fa-` name class, which is the same in every version. */
    public static function nameClass(string $name): string
    {
        return 'fa-'.$name;
    }

    private static function isModifier(string $bare): bool
    {
        static $modifiers = [
            'fw', 'li', 'border', 'pull-left', 'pull-right', 'spin', 'spin-pulse', 'spin-reverse',
            'pulse', 'beat', 'fade', 'beat-fade', 'bounce', 'shake', 'flip', 'flip-horizontal',
            'flip-vertical', 'flip-both', 'rotate-90', 'rotate-180', 'rotate-270', 'rotate-by',
            'inverse', 'stack', 'stack-1x', 'stack-2x', 'swap-opacity', 'xs', 'sm', 'lg', 'xl',
            '2xl', 'icon',
        ];

        return in_array($bare, $modifiers, true)
            || (bool) preg_match('/^\d+x$/', $bare);
    }
}
