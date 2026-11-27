<?php

namespace justinholtweb\awesemo\fields;

use Craft;
use craft\base\ElementInterface;
use craft\base\Field;
use craft\helpers\Cp;
use craft\helpers\Html;
use craft\helpers\Json;
use GraphQL\Type\Definition\Type;
use justinholtweb\awesemo\gql\types\IconInputType;
use justinholtweb\awesemo\gql\types\IconType;
use justinholtweb\awesemo\models\Icon;
use justinholtweb\awesemo\models\RenderOptions;
use justinholtweb\awesemo\Plugin;
use justinholtweb\awesemo\web\assets\editor\EditorAsset;
use yii\db\Schema;

/**
 * One icon, chosen from the same picker the editors use.
 *
 * The value is an {@see Icon}, which renders itself — `{{ entry.icon }}` is the whole template
 * side of this field, and it obeys the site's render mode like everything else.
 */
class IconField extends Field
{
    /** Restrict the picker to these styles. Empty means everything the catalogue has. */
    public array $allowedStyles = [];

    /** Let the author set size, fixed width and animation per value, not just which icon. */
    public bool $showOptions = false;

    /** Pre-selected icon for a new value, as anything {@see Icon::fromValue()} understands. */
    public string $defaultIcon = '';

    public static function displayName(): string
    {
        return Craft::t('awesemo', 'Icon');
    }

    public static function icon(): string
    {
        return 'star';
    }

    public static function phpType(): string
    {
        return Icon::class . '|null';
    }

    public static function dbType(): array|string|null
    {
        return Schema::TYPE_TEXT;
    }

    public function normalizeValue(mixed $value, ?ElementInterface $element = null): mixed
    {
        if ($value instanceof Icon) {
            return $value;
        }

        // A brand-new value takes the field's default; a stored one does not, or changing the
        // default would rewrite every entry that deliberately has no icon.
        if (($value === null || $value === '') && $this->defaultIcon !== '' && $element?->id === null) {
            return Plugin::getInstance()->icons->resolve($this->defaultIcon, false);
        }

        return Icon::fromValue($value);
    }

    public function serializeValue(mixed $value, ?ElementInterface $element = null): mixed
    {
        $icon = $value instanceof Icon ? $value : Icon::fromValue($value);

        return $icon === null ? null : Json::encode($icon->forStorage());
    }

    protected function inputHtml(mixed $value, ?ElementInterface $element = null, bool $inline = false): string
    {
        $view = Craft::$app->getView();
        $view->registerAssetBundle(EditorAsset::class);

        $icon = $value instanceof Icon ? $value : Icon::fromValue($value);

        return $view->renderTemplate('awesemo/_field/input', [
            'field' => $this,
            // Raw, both of them. Craft namespaces the *returned* HTML itself, so anything
            // namespaced on the way out comes back as `fields[fields][handle]` and an id nothing
            // can find. The JS gets the namespaced id separately, because a `{% js %}` block is
            // registered with the view rather than nested in the field's markup.
            'id' => $this->getInputId(),
            'namespacedId' => $view->namespaceInputId($this->getInputId()),
            'name' => $this->handle,
            'icon' => $icon,
            'multiple' => false,
            'value' => $icon ? Json::encode($icon->forStorage()) : '',
            'config' => $this->pickerConfig(),
        ]);
    }

    public function getSettingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('awesemo/_field/settings', [
            'field' => $this,
            'styles' => Plugin::getInstance()->catalog->styles(),
            'multiple' => false,
        ]);
    }

    public function getSearchKeywords(mixed $value, ElementInterface $element): string
    {
        $icon = $value instanceof Icon ? $value : Icon::fromValue($value);

        if ($icon === null) {
            return '';
        }

        $definition = $icon->getDefinition();

        return implode(' ', array_filter(array_merge(
            [$icon->name, $icon->style, $definition?->getLabel() ?? ''],
            $definition?->terms ?? [],
        )));
    }

    public function isValueEmpty(mixed $value, ElementInterface $element): bool
    {
        return ($value instanceof Icon ? $value : Icon::fromValue($value)) === null;
    }

    /**
     * The icon as an `AwesemoIcon` object — name, style, classes, code point, path data and
     * rendered markup, each computed only when a query asks for it.
     */
    public function getContentGqlType(): Type|array
    {
        return IconType::getType();
    }

    /**
     * What a GraphQL mutation takes — and, because Craft's MCP server infers a field's input
     * schema from this when the field declares none, what an agent's `elements_update` takes too.
     */
    public function getContentGqlMutationArgumentType(): Type|array
    {
        return [
            'name' => $this->handle,
            'type' => IconInputType::getType(),
            'description' => $this->instructions,
        ];
    }

    public function getElementValidationRules(): array
    {
        return ['validateIcons'];
    }

    /**
     * The picker only offers icons that exist. Everything else that writes a value — GraphQL,
     * MCP, an import, a PHP script — does not go through the picker, so check here.
     *
     * Only a value that changed is checked: an icon Font Awesome dropped in a later version
     * should not stop anyone saving an unrelated edit to the entry. Health reports those.
     */
    public function validateIcons(ElementInterface $element): void
    {
        if ($element->id !== null && !$element->isFieldDirty($this->handle)) {
            return;
        }

        $value = $element->getFieldValue($this->handle);
        $icons = is_array($value) ? $value : [$value];
        $plugin = Plugin::getInstance();

        foreach ($icons as $icon) {
            $icon = $icon instanceof Icon ? $icon : Icon::fromValue($icon);

            if ($icon === null || $plugin->icons->exists($icon)) {
                continue;
            }

            $element->addError($this->handle, Craft::t('awesemo', '“{name}” isn’t an icon in this site’s Font Awesome.', [
                'name' => $icon->getIsCustom() ? 'custom:' . $icon->name : $icon->name,
            ]));
        }
    }

    /** The element index column: the icon itself, which is the only useful preview there is. */
    protected function previewHtml(mixed $value, ElementInterface $element): string
    {
        $icon = $value instanceof Icon ? $value : Icon::fromValue($value);

        if ($icon === null) {
            return '';
        }

        return Html::tag('span', $icon->render(new RenderOptions()) . ' ' . Html::encode($icon->name), [
            'class' => 'awesemo-preview',
        ]);
    }

    /** @return array<string, mixed> */
    protected function pickerConfig(): array
    {
        return [
            'styles' => $this->allowedStyles,
            'showOptions' => $this->showOptions,
        ];
    }
}
