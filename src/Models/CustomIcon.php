<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Models;

use CraftCms\Cms\Component\Component;
use Illuminate\Validation\Rule;
use JustinHoltWeb\Awesemo\Database\Tables;
use JustinHoltWeb\Awesemo\Helpers\Names;
use Override;

use function CraftCms\Cms\t;

/**
 * An SVG the site uploaded, used exactly like a Font Awesome icon.
 *
 * Stored as the inner markup of a sanitised `<svg>` plus its viewBox, so it renders through the
 * same path as a Font Awesome icon in SVG mode — same classes, same sizing, same accessibility
 * handling — and a template never has to know which kind it is holding.
 */
class CustomIcon extends Component
{
    public ?int $id = null;

    public string $name = '';

    public string $label = '';

    /** @var string[] */
    public array $keywords = [];

    public int $width = 512;

    public int $height = 512;

    /** The sanitised innards of the SVG: paths, groups, shapes. Never a whole document. */
    public string $body = '';

    public ?string $uid = null;

    public ?string $dateCreated = null;

    public ?string $dateUpdated = null;

    #[Override]
    public function getRules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:128',
                'regex:/^[a-z0-9][a-z0-9-]*$/',
                Rule::unique(Tables::CUSTOM_ICONS, 'name')->ignore($this->id),
            ],
            'label' => ['nullable', 'string', 'max:255'],
            'body' => ['required', 'string'],
            'width' => ['integer', 'min:1'],
            'height' => ['integer', 'min:1'],
        ];
    }

    #[Override]
    public function getMessages(): array
    {
        return [
            'name.regex' => t('A name is lower case letters, numbers and dashes — the part that goes after fa-.', category: 'awesemo'),
            'name.unique' => t('There is already an icon called that.', category: 'awesemo'),
            'body.required' => t('Upload or paste an SVG.', category: 'awesemo'),
        ];
    }

    public function addError(string $attribute, string $message): void
    {
        $this->errors()->add($attribute, $message);
    }

    /** @return array<string, list<string>>|list<string> */
    public function getErrors(?string $attribute = null): array
    {
        return $attribute === null ? $this->errors()->getMessages() : $this->errors()->get($attribute);
    }

    public function hasErrors(?string $attribute = null): bool
    {
        return $attribute === null ? $this->errors()->isNotEmpty() : $this->errors()->has($attribute);
    }

    public function getLabel(): string
    {
        return $this->label !== '' ? $this->label : ucwords(str_replace('-', ' ', $this->name));
    }

    public function getViewBox(): string
    {
        return '0 0 '.$this->width.' '.$this->height;
    }

    public function toDefinition(): IconDefinition
    {
        return new IconDefinition(
            name: $this->name,
            label: $this->getLabel(),
            styles: ['custom'],
            families: ['custom'],
            terms: $this->keywords,
            custom: true,
        );
    }

    public function toIcon(): Icon
    {
        return new Icon(name: $this->name, style: 'custom', family: 'custom');
    }

    public function setKeywords(mixed $value): void
    {
        if (is_string($value)) {
            $value = preg_split('/[\s,]+/', $value) ?: [];
        }

        $this->keywords = array_values(array_filter(array_map(
            static fn ($keyword) => is_scalar($keyword) ? strtolower(trim((string) $keyword)) : null,
            (array) $value,
        )));
    }

    public function setName(mixed $value): void
    {
        $this->name = Names::normalizeName((string) $value);
    }

    /** @return array<string, mixed> */
    public function forJson(): array
    {
        return [
            'name' => $this->name,
            'label' => $this->getLabel(),
            'styles' => ['custom'],
            'families' => ['custom'],
            'unicode' => '',
            'terms' => $this->keywords,
            'categories' => [],
            'custom' => true,
        ];
    }
}
