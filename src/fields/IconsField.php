<?php

namespace justinholtweb\awesemo\fields;

use Craft;
use craft\base\ElementInterface;
use craft\helpers\Html;
use craft\helpers\Json;
use GraphQL\Type\Definition\Type;
use justinholtweb\awesemo\gql\types\IconInputType;
use justinholtweb\awesemo\gql\types\IconType;
use justinholtweb\awesemo\models\Icon;
use justinholtweb\awesemo\models\RenderOptions;
use justinholtweb\awesemo\Plugin;
use justinholtweb\awesemo\web\assets\editor\EditorAsset;

/**
 * A list of icons, in the author's order.
 *
 * The counterpart to {@see IconField}: use that one for "the icon for this entry", and this one
 * for a feature list, a set of social links, a row of badges.
 */
class IconsField extends IconField
{
    /** 0 for no limit. */
    public int $maxIcons = 0;

    public static function displayName(): string
    {
        return Craft::t('awesemo', 'Icons');
    }

    public static function phpType(): string
    {
        return 'array';
    }

    public function normalizeValue(mixed $value, ?ElementInterface $element = null): mixed
    {
        if (is_array($value) && ($value === [] || $value[0] instanceof Icon)) {
            return $value;
        }

        if (is_string($value)) {
            $value = Json::decodeIfJson($value);
        }

        if (!is_array($value)) {
            return [];
        }

        $icons = [];

        foreach ($value as $item) {
            $icon = Icon::fromValue($item);

            if ($icon !== null) {
                $icons[] = $icon;
            }
        }

        return $icons;
    }

    public function serializeValue(mixed $value, ?ElementInterface $element = null): mixed
    {
        $icons = $this->normalizeValue($value, $element);

        if (!$icons) {
            return null;
        }

        return Json::encode(array_map(static fn(Icon $icon) => $icon->forStorage(), $icons));
    }

    protected function inputHtml(mixed $value, ?ElementInterface $element = null, bool $inline = false): string
    {
        $view = Craft::$app->getView();
        $view->registerAssetBundle(EditorAsset::class);

        $icons = $this->normalizeValue($value, $element);

        return $view->renderTemplate('awesemo/_field/input', [
            'field' => $this,
            // Raw, both of them. Craft namespaces the *returned* HTML itself, so anything
            // namespaced on the way out comes back as `fields[fields][handle]` and an id nothing
            // can find. The JS gets the namespaced id separately, because a `{% js %}` block is
            // registered with the view rather than nested in the field's markup.
            'id' => $this->getInputId(),
            'namespacedId' => $view->namespaceInputId($this->getInputId()),
            'name' => $this->handle,
            'icons' => $icons,
            'icon' => null,
            'multiple' => true,
            'value' => $icons ? Json::encode(array_map(static fn(Icon $icon) => $icon->forStorage(), $icons)) : '',
            'config' => $this->pickerConfig() + ['max' => $this->maxIcons],
        ]);
    }

    public function getSettingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('awesemo/_field/settings', [
            'field' => $this,
            'styles' => Plugin::getInstance()->catalog->styles(),
            'multiple' => true,
        ]);
    }

    public function getSearchKeywords(mixed $value, ElementInterface $element): string
    {
        $keywords = [];

        foreach ($this->normalizeValue($value, $element) as $icon) {
            $keywords[] = $icon->name;
            $keywords[] = $icon->getLabel();
        }

        return implode(' ', $keywords);
    }

    public function isValueEmpty(mixed $value, ElementInterface $element): bool
    {
        return $this->normalizeValue($value, $element) === [];
    }

    /** A list of `AwesemoIcon` objects, in the author's order. */
    public function getContentGqlType(): Type|array
    {
        return Type::listOf(Type::nonNull(IconType::getType()));
    }

    /** A list of icons, in order. See {@see IconField::getContentGqlMutationArgumentType()}. */
    public function getContentGqlMutationArgumentType(): Type|array
    {
        return [
            'name' => $this->handle,
            'type' => Type::listOf(Type::nonNull(IconInputType::getType())),
            'description' => $this->instructions,
        ];
    }

    public function validateIcons(ElementInterface $element): void
    {
        parent::validateIcons($element);

        if ($this->maxIcons <= 0 || ($element->id !== null && !$element->isFieldDirty($this->handle))) {
            return;
        }

        $count = count($this->normalizeValue($element->getFieldValue($this->handle), $element));

        if ($count > $this->maxIcons) {
            $element->addError($this->handle, Craft::t('awesemo', 'Choose no more than {max, number} {max, plural, =1{icon} other{icons}}.', [
                'max' => $this->maxIcons,
            ]));
        }
    }

    protected function previewHtml(mixed $value, ElementInterface $element): string
    {
        $html = '';

        foreach (array_slice($this->normalizeValue($value, $element), 0, 8) as $icon) {
            $html .= $icon->render(new RenderOptions()) . ' ';
        }

        return Html::tag('span', trim($html), ['class' => 'awesemo-preview']);
    }
}
