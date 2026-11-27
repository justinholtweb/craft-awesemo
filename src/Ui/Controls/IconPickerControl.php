<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Ui\Controls;

use CraftCms\Cms\Support\Html;
use CraftCms\Cms\Support\Json;
use CraftCms\Cms\Ui\Contracts\ReadableValueControl;
use CraftCms\Cms\Ui\Contracts\WritableValueControl;
use CraftCms\Cms\Ui\ControlPayload;
use CraftCms\Cms\Ui\Controls\Control;
use CraftCms\Cms\Ui\UiHtmlRenderer;
use JustinHoltWeb\Awesemo\Models\Icon;
use JustinHoltWeb\Awesemo\Plugin;
use Override;
use Throwable;

use function CraftCms\Cms\t;

/**
 * The Icon and Icons field input.
 *
 * The control's value is the field's storage shape — `{name, style, family, options?}`, or a list
 * of them for an Icons field — so a value copied between fields, compared on the Compare screen
 * or posted back is exactly what gets saved. The Vue component (`awesemo:picker`, an unbundled ES
 * module in `resources/modules/`) draws the current icons and opens the picker over Awesemo's own
 * catalogue, which is what Craft's own icon picker can't do: it only knows Craft's bundled set.
 *
 * Icons already chosen are rendered server-side into `previews`, so the input shows them without
 * a round trip; anything chosen later comes back from the picker with its own preview.
 */
class IconPickerControl extends Control implements ReadableValueControl, WritableValueControl
{
    public const string COMPONENT = 'awesemo:picker';

    private bool $multiple = false;

    private int $max = 1;

    /** @var list<string> */
    private array $styles = [];

    private bool $showOptions = false;

    /** @var array<string, array{label: string, html: string}> */
    private array $previews = [];

    public static function renderHtml(ControlPayload $control, mixed $value, array $attributes, UiHtmlRenderer $renderer): string
    {
        // Without JavaScript: the stored JSON, editable, which the field normalises like any other
        // value. The previews say what it currently is.
        $previews = '';

        foreach ((array) ($control->props['previews'] ?? []) as $preview) {
            $previews .= Html::tag('span', (string) ($preview['html'] ?? '').' '.Html::encode((string) ($preview['label'] ?? '')), ['class' => 'awesemo-field__static']);
        }

        return $previews.Html::textarea((string) ($attributes['name'] ?? ''), $value === null || $value === [] ? '' : Json::encode($value), [
            'id' => $attributes['id'] ?? null,
            'class' => ['text', 'code', 'w-full'],
            'rows' => 2,
            'disabled' => $attributes['disabled'] ?? ($attributes['name'] === null),
            'readonly' => $attributes['readonly'] ?? false,
            'aria' => [
                'invalid' => $attributes['aria']['invalid'] ?? null,
                'describedby' => $attributes['aria']['describedby'] ?? null,
            ],
        ])->render();
    }

    public function component(): string
    {
        return self::COMPONENT;
    }

    public function multiple(bool $multiple = true): static
    {
        $this->multiple = $multiple;

        return $this;
    }

    /** 0 for no limit. Ignored for a single-icon field. */
    public function max(int $max): static
    {
        $this->max = max(0, $max);

        return $this;
    }

    /** @param  list<string>  $styles */
    public function styles(array $styles): static
    {
        $this->styles = array_values(array_filter($styles, 'is_string'));

        return $this;
    }

    public function showOptions(bool $showOptions = true): static
    {
        $this->showOptions = $showOptions;

        return $this;
    }

    /** @param  list<Icon>  $icons */
    public function previews(array $icons): static
    {
        foreach ($icons as $icon) {
            $this->previews[$icon->getKey()] = self::preview($icon);
        }

        return $this;
    }

    /**
     * One icon as the picker draws it: SVG when there is path data, the web font otherwise.
     *
     * @return array{label: string, html: string}
     */
    public static function preview(Icon $icon): array
    {
        try {
            $html = (string) $icon->render(['mode' => 'svg', 'class' => 'awesemo-field__icon']);
        } catch (Throwable) {
            $html = '';
        }

        return ['label' => $icon->getLabel(), 'html' => $html];
    }

    #[Override]
    public function emptyValue(): mixed
    {
        return $this->multiple ? [] : null;
    }

    #[Override]
    public function valueProps(): array
    {
        return ['previews'];
    }

    #[Override]
    public function getValueScope(): ?string
    {
        // Values copy between Awesemo fields of the same kind: a list into a list, one into one.
        return parent::getValueScope() ?? 'awesemo:'.($this->multiple ? 'icons' : 'icon');
    }

    /** @return array<string, mixed> */
    #[Override]
    public function props(mixed $value = null): array
    {
        $source = null;

        try {
            $source = Plugin::getInstance()->sources->getSource();
        } catch (Throwable) {
        }

        return [
            'multiple' => $this->multiple,
            'max' => $this->multiple ? $this->max : 1,
            'styles' => $this->styles,
            'showOptions' => $this->showOptions,
            // A list, since icon keys as object keys could serialise either way.
            'previews' => array_map(
                static fn (string $key, array $preview) => ['key' => $key] + $preview,
                array_keys($this->previews),
                array_values($this->previews),
            ),
            // The picker draws web-font icons, so the CP needs the site's Font Awesome too.
            'cssUrls' => $source !== null ? array_values($source->getCpCssUrls()) : [],
            'jsUrls' => $source !== null ? array_values($source->jsUrls) : [],
            'labels' => self::labels(),
        ];
    }

    /**
     * The picker's strings, translated server-side: the Craft 6 CP has no `Craft.t()` for a
     * plugin's own category.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        $strings = [
            'choose' => 'Choose an icon',
            'add' => 'Add an icon',
            'replace' => 'Replace',
            'remove' => 'Remove',
            'moveUp' => 'Move up',
            'moveDown' => 'Move down',
            'empty' => 'No icon chosen.',
            'search' => 'Search icons',
            'allStyles' => 'All styles',
            'loadMore' => 'Load more',
            'loading' => 'Loading…',
            'cancel' => 'Cancel',
            'nothing' => 'Nothing matched “{search}”.',
            'count' => '{shown} of {total}',
            'failed' => 'Could not load the icon list.',
            'notBuilt' => 'The icon catalogue could not be built. The Health screen says why.',
            'defaultSize' => 'Default size',
            'fixedWidth' => 'Fixed width',
            'title' => 'Choose an icon',
            'icon' => 'Icon',
        ];

        return array_map(static fn (string $message) => t($message, category: 'awesemo'), $strings);
    }
}
