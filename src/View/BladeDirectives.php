<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\View;

use Illuminate\Support\Facades\Blade;
use JustinHoltWeb\Awesemo\Twig\Extension;
use JustinHoltWeb\Awesemo\View\Components\Icon;

/**
 * The Blade side of `awesemo()` and `|awesemoIcons`, for Craft 6 sites that write Blade views.
 *
 * ```blade
 * {{-- an icon, in the site's render mode --}}
 * at-awesemo('brands:github', ['size' => 'lg'])
 * {{-- Font Awesome markup in rich text, upgraded --}}
 * at-awesemoIcons($entry->body)
 * <x-awesemo-icon name="solid:user" size="2x" label="Account" />
 * ```
 *
 * (`at-` is `@`, which a docblock cannot start a line with.)
 *
 * Every one of them goes through the same renderer as Twig, so a Blade view and a Twig template
 * can never disagree about what an icon looks like.
 */
final class BladeDirectives
{
    public static function register(): void
    {
        Blade::directive('awesemo', static fn (string $expression): string => "<?php echo \\JustinHoltWeb\\Awesemo\\View\\BladeDirectives::icon({$expression}); ?>");

        Blade::directive('awesemoIcons', static fn (string $expression): string => "<?php echo \\JustinHoltWeb\\Awesemo\\View\\BladeDirectives::upgrade({$expression}); ?>");

        Blade::component('awesemo-icon', Icon::class);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public static function icon(mixed $value, array $options = []): string
    {
        return (string) (new Extension)->render($value, $options);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public static function upgrade(mixed $html, array $options = []): string
    {
        return (string) (new Extension)->upgrade($html, $options);
    }
}
