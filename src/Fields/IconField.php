<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Fields;

use Closure;
use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Element\Element;
use CraftCms\Cms\Element\Validation\ElementRules;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Field\Contracts\McpOutputFieldInterface;
use CraftCms\Cms\Field\Contracts\PreviewableFieldInterface;
use CraftCms\Cms\Field\Field;
use CraftCms\Cms\Field\FieldContext;
use CraftCms\Cms\Mcp\McpOutputContext;
use CraftCms\Cms\Support\Html;
use CraftCms\Cms\Support\Json;
use CraftCms\Cms\Ui\Contracts\Control;
use CraftCms\Cms\Ui\Controls\Choice;
use CraftCms\Cms\Ui\Controls\Lightswitch;
use CraftCms\Cms\Ui\Controls\Text;
use CraftCms\Cms\Ui\Enums\ChoicePresentation;
use CraftCms\Cms\Ui\Enums\ControlMode;
use CraftCms\Cms\Ui\Nodes\Field as UiField;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\Ui\UiContext;
use GraphQL\Type\Definition\Type;
use JustinHoltWeb\Awesemo\Gql\Types\IconInputType;
use JustinHoltWeb\Awesemo\Gql\Types\IconType;
use JustinHoltWeb\Awesemo\Models\Icon;
use JustinHoltWeb\Awesemo\Models\RenderOptions;
use JustinHoltWeb\Awesemo\Plugin;
use JustinHoltWeb\Awesemo\Ui\Controls\IconPickerControl;
use Override;
use Throwable;

use function CraftCms\Cms\t;

/**
 * One icon, chosen from the same picker the editors use.
 *
 * The value is an {@see Icon}, which renders itself — `{{ entry.icon }}` is the whole template
 * side of this field, and it obeys the site's render mode like everything else.
 *
 * Stored exactly as Awesemo 5 stored it — a JSON string of `{name, style, family, options?}` —
 * so content saved on Craft 5 loads unchanged and rows written by either version are identical.
 */
class IconField extends Field implements McpOutputFieldInterface, PreviewableFieldInterface
{
    /**
     * @var list<string>|null Restrict the picker to these styles. Empty means everything the
     *                        catalogue has. Nullable because an empty checkbox group posts null.
     */
    public ?array $allowedStyles = [];

    /** Let the author set size and fixed width per value, not just which icon. */
    public bool $showOptions = false;

    /** Pre-selected icon for a new value, as anything {@see Icon::fromValue()} understands. */
    public ?string $defaultIcon = null;

    #[Override]
    public static function displayName(): string
    {
        return t('Icon', category: 'awesemo');
    }

    #[Override]
    public static function icon(): string
    {
        return 'star';
    }

    #[Override]
    public static function phpType(): string
    {
        return '\\'.Icon::class.'|null';
    }

    /** Whether the value is a list. */
    public function isMultiple(): bool
    {
        return false;
    }

    // Settings
    // -------------------------------------------------------------------------

    #[Override]
    public function getRules(): array
    {
        return array_merge(parent::getRules(), [
            'defaultIcon' => ['nullable', 'string', 'max:200'],
            'allowedStyles' => ['nullable', 'array'],
            'showOptions' => ['boolean'],
        ]);
    }

    /**
     * The settings form. Its instructions are also what Craft's MCP `component_types_get` tool
     * describes the field's configuration with.
     */
    #[Override]
    public function settingsUi(UiContext $context = new UiContext): Ui
    {
        return Ui::make($this->settingsNodes());
    }

    /** @return list<mixed> */
    protected function settingsNodes(): array
    {
        $styles = [];

        try {
            $styles = Plugin::getInstance()->catalog->styles();
        } catch (Throwable) {
            // No catalogue yet: the style list is simply empty until there is one.
        }

        $nodes = [
            UiField::make(t('Default icon', category: 'awesemo'), Text::make('defaultIcon')->placeholder('solid:star'))
                ->instructions(t('Pre-selected on new entries only — changing it never rewrites entries that already exist. Any spelling a template accepts: `star`, `solid:star`, `fa-solid fa-star`.', category: 'awesemo')),
        ];

        if ($styles !== []) {
            $nodes[] = UiField::make(t('Styles authors may choose', category: 'awesemo'), Choice::make('allowedStyles')
                ->multiple()
                ->presentation(ChoicePresentation::Checkboxes)
                ->options(array_map(static fn (string $style) => ['label' => $style, 'value' => $style], $styles)))
                ->instructions(t('Narrows the picker’s style list. Leave all unchecked for no restriction.', category: 'awesemo'));
        }

        $nodes[] = UiField::make(t('Let authors set size and fixed width', category: 'awesemo'), Lightswitch::make('showOptions'))
            ->instructions(t('Off keeps the field to one decision: which icon. On is for the places where an author genuinely needs the icon bigger.', category: 'awesemo'));

        return $nodes;
    }

    // Values
    // -------------------------------------------------------------------------

    #[Override]
    public function normalizeValue(mixed $value, ?ElementInterface $element): mixed
    {
        if ($value instanceof Icon) {
            return $value;
        }

        // A brand-new value takes the field's default; a stored one does not, or changing the
        // default would rewrite every entry that deliberately has no icon.
        if (($value === null || $value === '') && ($this->defaultIcon ?? '') !== '' && $element?->id === null) {
            return Plugin::getInstance()->icons->resolve($this->defaultIcon, false);
        }

        return Icon::fromValue($value);
    }

    #[Override]
    public function serializeValue(mixed $value, ?ElementInterface $element): mixed
    {
        $icon = $value instanceof Icon ? $value : Icon::fromValue($value);

        return $icon === null ? null : Json::encode($icon->forStorage());
    }

    #[Override]
    public function isValueEmpty(mixed $value, ElementInterface $element): bool
    {
        return $this->icons($value) === [];
    }

    /**
     * Every icon in a value, whatever shape it arrived in.
     *
     * @return list<Icon>
     */
    public function icons(mixed $value): array
    {
        $icon = $value instanceof Icon ? $value : Icon::fromValue($value);

        return $icon === null ? [] : [$icon];
    }

    #[Override]
    protected function searchKeywords(mixed $value, ElementInterface $element): string
    {
        $keywords = [];

        foreach ($this->icons($value) as $icon) {
            $definition = $icon->getDefinition();
            $keywords = array_merge($keywords, [$icon->name, $icon->style, $definition?->getLabel() ?? ''], $definition->terms ?? []);
        }

        return implode(' ', array_filter($keywords));
    }

    // Validation
    // -------------------------------------------------------------------------

    /**
     * The picker only offers icons that exist. Everything else that writes a value — GraphQL,
     * MCP, an import, a PHP script — does not go through the picker, so check here.
     *
     * Only a value that changed is checked: an icon Font Awesome dropped in a later version
     * should not stop anyone saving an unrelated edit to the entry. Health reports those. Draft
     * saves are not checked at all, as in Awesemo 5.
     */
    #[Override]
    public function getElementRules(ElementInterface $element): array
    {
        return [
            function (string $attribute, mixed $value, Closure $fail) use ($element): void {
                foreach ($this->valueErrors($element, $value) as $error) {
                    $fail($error);
                }
            },
        ];
    }

    /**
     * @return list<string>
     */
    public function valueErrors(ElementInterface $element, mixed $value): array
    {
        if ($element instanceof Element && $element->ruleset->getScenario() === ElementRules::SCENARIO_ESSENTIALS) {
            return [];
        }

        if ($element->id !== null && ! $element->isFieldDirty($this->handle)) {
            return [];
        }

        $icons = Plugin::getInstance()->icons;
        $errors = [];

        foreach ($this->icons($value) as $icon) {
            if (! $icons->exists($icon)) {
                $errors[] = t('“{name}” isn’t an icon in this site’s Font Awesome.', [
                    'name' => $icon->getIsCustom() ? 'custom:'.$icon->name : $icon->name,
                ], category: 'awesemo');
            }
        }

        return $errors;
    }

    // Control panel
    // -------------------------------------------------------------------------

    #[Override]
    public function uiControl(FieldContext $context): Control
    {
        $icons = $this->icons($context->value instanceof Icon || is_array($context->value)
            ? $context->value
            : $this->normalizeValue($context->value, $context->element));

        return IconPickerControl::make($context->path)
            ->mode($context->mode)
            ->value($this->controlValue($icons))
            ->multiple($this->isMultiple())
            ->max($this->maxIcons())
            ->styles($this->allowedStyles ?? [])
            ->showOptions($this->showOptions)
            ->previews($icons);
    }

    /** 0 for no limit. */
    protected function maxIcons(): int
    {
        return 1;
    }

    /**
     * What the control holds: the storage shape, as an object (one icon) or a list.
     *
     * @param  list<Icon>  $icons
     */
    protected function controlValue(array $icons): mixed
    {
        return $icons === [] ? null : $icons[0]->forStorage();
    }

    /** The element index column: the icon itself, which is the only useful preview there is. */
    #[Override]
    public function getPreviewHtml(mixed $value, ElementInterface $element): string
    {
        $icons = array_slice($this->icons($value), 0, 8);

        if ($icons === []) {
            return '';
        }

        $html = '';

        foreach ($icons as $icon) {
            $html .= $icon->render(new RenderOptions).' ';
        }

        if (count($icons) === 1) {
            $html .= Html::encode($icons[0]->name);
        }

        return Html::tag('span', trim($html), ['class' => 'awesemo-preview']);
    }

    #[Override]
    public function previewPlaceholderHtml(mixed $value, ?ElementInterface $element): string
    {
        return $this->getPreviewHtml(Icon::fromValue('solid:star'), $element ?? new Entry);
    }

    // GraphQL and MCP
    // -------------------------------------------------------------------------

    /**
     * The icon as an `AwesemoIcon` object — name, style, classes, code point, path data and
     * rendered markup, each computed only when a query asks for it.
     */
    #[Override]
    public function getContentGqlType(): Type|array
    {
        return IconType::getType();
    }

    /**
     * What a GraphQL mutation takes — and what an agent's `elements_update` takes too. The field
     * deliberately has no `getInputSchema()`: without one, Craft's MCP server infers the schema
     * from this type *and runs its normaliser*, which resolves any spelling (`fa fa-thumbs-o-up`)
     * before the value is stored. A field with its own schema gets the raw value instead.
     */
    #[Override]
    public function getContentGqlMutationArgumentType(): Type|array
    {
        return [
            'name' => $this->handle,
            'type' => IconInputType::getType(),
            'description' => $this->instructions,
        ];
    }

    /** The icon as an object — `{name, style, family, key, label, classes}` — not the storage string. */
    #[Override]
    public function getMcpValue(mixed $value, ElementInterface $element, McpOutputContext $context): mixed
    {
        $icons = array_map(static fn (Icon $icon) => $icon->jsonSerialize(), $this->icons($value));

        return $this->isMultiple() ? $icons : ($icons[0] ?? null);
    }

    /** Whether a control mode lets the author change the value. */
    protected static function editable(ControlMode $mode): bool
    {
        return $mode === ControlMode::Editable;
    }
}
