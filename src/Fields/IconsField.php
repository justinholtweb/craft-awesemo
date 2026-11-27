<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Fields;

use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Support\Json;
use CraftCms\Cms\Ui\Controls\Number;
use CraftCms\Cms\Ui\Nodes\Field as UiField;
use GraphQL\Type\Definition\Type;
use JustinHoltWeb\Awesemo\Gql\Types\IconInputType;
use JustinHoltWeb\Awesemo\Gql\Types\IconType;
use JustinHoltWeb\Awesemo\Models\Icon;
use Override;

use function CraftCms\Cms\t;

/**
 * A list of icons, in the author's order.
 *
 * The counterpart to {@see IconField}: use that one for "the icon for this entry", and this one
 * for a feature list, a set of social links, a row of badges.
 */
class IconsField extends IconField
{
    /** 0 (or empty) for no limit. */
    public ?int $maxIcons = 0;

    #[Override]
    public static function displayName(): string
    {
        return t('Icons', category: 'awesemo');
    }

    #[Override]
    public static function phpType(): string
    {
        return 'array<\\'.Icon::class.'>';
    }

    #[Override]
    public function isMultiple(): bool
    {
        return true;
    }

    #[Override]
    public function getRules(): array
    {
        return array_merge(parent::getRules(), [
            'maxIcons' => ['nullable', 'integer', 'min:0'],
        ]);
    }

    #[Override]
    protected function settingsNodes(): array
    {
        $nodes = parent::settingsNodes();
        $nodes[] = UiField::make(t('Maximum icons', category: 'awesemo'), Number::make('maxIcons')->min(0))
            ->instructions(t('0 for no limit. Enforced on every save, from the picker, GraphQL, MCP or an import.', category: 'awesemo'));

        return $nodes;
    }

    /** @return list<Icon> */
    #[Override]
    public function normalizeValue(mixed $value, ?ElementInterface $element): mixed
    {
        return $this->icons($value);
    }

    #[Override]
    public function icons(mixed $value): array
    {
        if ($value instanceof Icon) {
            return [$value];
        }

        if (is_string($value)) {
            $value = Json::decodeIfJson($value);
        }

        if (! is_array($value)) {
            return [];
        }

        // A single stored object rather than a list (a field switched from Icon to Icons).
        if (isset($value['name'])) {
            $value = [$value];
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

    #[Override]
    public function serializeValue(mixed $value, ?ElementInterface $element): mixed
    {
        $icons = $this->icons($value);

        if ($icons === []) {
            return null;
        }

        return Json::encode(array_map(static fn (Icon $icon) => $icon->forStorage(), $icons));
    }

    /** @return list<string> */
    #[Override]
    public function valueErrors(ElementInterface $element, mixed $value): array
    {
        $errors = parent::valueErrors($element, $value);

        if (($this->maxIcons ?? 0) <= 0 || ($element->id !== null && ! $element->isFieldDirty($this->handle))) {
            return $errors;
        }

        if (count($this->icons($value)) > $this->maxIcons) {
            $errors[] = t('Choose no more than {max, number} {max, plural, =1{icon} other{icons}}.', [
                'max' => $this->maxIcons,
            ], category: 'awesemo');
        }

        return $errors;
    }

    #[Override]
    protected function maxIcons(): int
    {
        return max(0, $this->maxIcons ?? 0);
    }

    #[Override]
    protected function controlValue(array $icons): mixed
    {
        return array_map(static fn (Icon $icon) => $icon->forStorage(), $icons);
    }

    /** A list of `AwesemoIcon` objects, in the author's order. */
    #[Override]
    public function getContentGqlType(): Type|array
    {
        return Type::listOf(Type::nonNull(IconType::getType()));
    }

    /** A list of icons, in order. See {@see IconField::getContentGqlMutationArgumentType()}. */
    #[Override]
    public function getContentGqlMutationArgumentType(): Type|array
    {
        return [
            'name' => $this->handle,
            'type' => Type::listOf(Type::nonNull(IconInputType::getType())),
            'description' => $this->instructions,
        ];
    }
}
