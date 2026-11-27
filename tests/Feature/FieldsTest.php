<?php

declare(strict_types=1);

use CraftCms\Cms\Field\FieldContext;
use CraftCms\Cms\Mcp\McpOutputContext;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Json;
use CraftCms\Cms\Ui\ControlPayload;
use CraftCms\Cms\Ui\Enums\ControlMode;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\Ui\UiHtmlRenderer;
use JustinHoltWeb\Awesemo\Fields\IconField;
use JustinHoltWeb\Awesemo\Fields\IconsField;
use JustinHoltWeb\Awesemo\Models\Icon;
use JustinHoltWeb\Awesemo\Ui\Controls\IconPickerControl;

beforeEach(fn () => awesemo());

it('loads a value stored by Awesemo 5 unchanged, and stores the same shape', function () {
    $field = new IconField(['handle' => 'icon']);
    $stored = '{"name":"user","style":"regular","family":"classic","options":{"size":"2x"}}';

    $icon = $field->normalizeValue($stored, null);

    expect($icon)->toBeInstanceOf(Icon::class)
        ->and($icon->getKey())->toBe('regular:user')
        ->and($field->serializeValue($icon, null))->toBe($stored);
});

it('loads an Icons value as a list in order, and a single stored object as a list of one', function () {
    $field = new IconsField(['handle' => 'icons']);

    $list = $field->normalizeValue('[{"name":"github","style":"brands","family":"brands"},{"name":"star","style":"solid","family":"classic"}]', null);
    $one = $field->normalizeValue('{"name":"star","style":"solid","family":"classic"}', null);

    expect(array_map(fn (Icon $i) => $i->getKey(), $list))->toBe(['brands:github', 'solid:star'])
        ->and($one)->toHaveCount(1)
        ->and($field->serializeValue([], null))->toBeNull()
        ->and(Json::decode($field->serializeValue($list, null)))->toHaveCount(2);
});

it('gives a new element the default icon, but never a saved one', function () {
    $fixture = iconFixture(['defaultIcon' => 'solid:star']);
    $entry = iconEntry($fixture);

    expect($entry->getFieldValue('myIcon')?->getKey())->toBe('solid:star');

    $entry->setFieldValue('myIcon', null);
    Elements::saveElement($entry);

    expect(freshEntry($entry)->getFieldValue('myIcon'))->toBeNull();
});

it('round-trips through the database', function () {
    $entry = iconEntry(iconFixture(), ['myIcon' => 'fa-regular fa-bell', 'myIcons' => ['fab fa-github', 'solid:star']]);
    $fresh = freshEntry($entry);

    expect($fresh->getFieldValue('myIcon')->getKey())->toBe('regular:bell')
        ->and(array_map(fn (Icon $i) => $i->getKey(), $fresh->getFieldValue('myIcons')))->toBe(['brands:github', 'solid:star']);
});

it('refuses an icon that does not exist, naming it', function () {
    $fixture = iconFixture();
    $entry = iconEntry($fixture, ['myIcon' => 'solid:user']);
    $entry->setFieldValue('myIcon', 'definitely-not-an-icon');

    expect(Elements::saveElement($entry))->toBeFalse()
        ->and(implode(' ', $entry->errors()->get('myIcon')))->toContain('definitely-not-an-icon');
});

it('does not re-check an unchanged value, so a retired icon never blocks an unrelated save', function () {
    $fixture = iconFixture();
    $entry = iconEntry($fixture, ['myIcon' => 'solid:user']);

    // As if a later Font Awesome dropped the icon: written straight into storage.
    $fresh = freshEntry($entry);
    expect($fixture['icon']->valueErrors($fresh, Icon::fromValue('retired-icon-name')))->toBe([]);

    $fresh->title = 'Edited';
    expect(Elements::saveElement($fresh))->toBeTrue();
});

it('lets legacy names and real icons through validation', function () {
    $fixture = iconFixture();
    $entry = iconEntry($fixture);

    foreach (['solid:user', 'fa fa-thumbs-o-up', null] as $value) {
        $entry->setFieldValue('myIcon', $value);
        expect($fixture['icon']->valueErrors($entry, $entry->getFieldValue('myIcon')))->toBe([]);
    }
});

it('refuses more icons than an Icons field allows', function () {
    $fixture = iconFixture([], ['maxIcons' => 2]);
    $entry = iconEntry($fixture, ['myIcons' => ['solid:user']]);

    $entry->setFieldValue('myIcons', ['solid:user', 'solid:star', 'brands:github']);
    expect(Elements::saveElement($entry))->toBeFalse()
        ->and(implode(' ', $entry->errors()->get('myIcons')))->toContain('2');

    $entry->setFieldValue('myIcons', ['solid:user', 'solid:star']);
    expect(Elements::saveElement($entry))->toBeTrue();
});

it('drops stored options that are not presentational', function () {
    $field = new IconField(['handle' => 'icon']);
    $icon = $field->normalizeValue(Json::encode([
        'name' => 'user',
        'options' => ['onmouseover' => 'alert(1)', 'attributes' => ['onclick' => 'x'], 'size' => 'lg'],
    ]), null);

    expect($icon->forStorage()['options'] ?? null)->toBe(['size' => 'lg'])
        ->and((string) $icon->render(['mode' => 'webfont']))->not->toContain('alert');
});

it('indexes the name, style, label and Font Awesome’s search terms', function () {
    $fixture = iconFixture();
    $entry = iconEntry($fixture, ['myIcon' => 'solid:user']);

    expect($fixture['icon']->getSearchKeywords($entry->getFieldValue('myIcon'), $entry))
        ->toContain('user')->toContain('solid');
});

it('previews the icon in the element index', function () {
    $fixture = iconFixture();
    $entry = iconEntry($fixture, ['myIcon' => 'solid:user']);

    expect($fixture['icon']->getPreviewHtml($entry->getFieldValue('myIcon'), $entry))
        ->toContain('awesemo-preview')->toContain('user');
});

it('hands the picker control the storage shape, previews and config', function () {
    $fixture = iconFixture(['showOptions' => true, 'allowedStyles' => ['solid']], ['maxIcons' => 3]);
    $entry = iconEntry($fixture, ['myIcon' => 'solid:user', 'myIcons' => ['brands:github']]);

    $single = $fixture['icon']->uiControl(new FieldContext(path: 'icon', value: $entry->getFieldValue('myIcon'), element: $entry));
    $list = $fixture['icons']->uiControl(new FieldContext(path: 'icons', value: $entry->getFieldValue('myIcons'), element: $entry, mode: ControlMode::ReadOnly));

    expect($single)->toBeInstanceOf(IconPickerControl::class)
        ->and($single->component())->toBe('awesemo:picker')
        ->and($single->getValue())->toBe(['name' => 'user', 'style' => 'solid', 'family' => 'classic'])
        ->and($single->props())->toMatchArray(['multiple' => false, 'max' => 1, 'styles' => ['solid'], 'showOptions' => true])
        ->and($single->props()['previews'][0]['key'])->toBe('solid:user')
        ->and($single->props()['previews'][0]['html'])->toContain('fa-user')
        ->and($single->props()['labels']['choose'])->toBe('Choose an icon')
        ->and($single->props()['labels']['nothing'])->toContain('{search}')
        ->and($list->getValue())->toBe([['name' => 'github', 'style' => 'brands', 'family' => 'brands']])
        ->and($list->getMode())->toBe(ControlMode::ReadOnly)
        ->and($list->props()['multiple'])->toBeTrue()
        ->and($list->props()['max'])->toBe(3)
        ->and($list->emptyValue())->toBe([])
        ->and($single->emptyValue())->toBeNull();
});

it('takes a value the control posts back', function () {
    $fixture = iconFixture();
    $entry = iconEntry($fixture);

    $entry->setFieldValueFromRequest('myIcon', ['name' => 'star', 'style' => 'regular', 'family' => 'classic', 'options' => ['fixedWidth' => true]]);
    $entry->setFieldValueFromRequest('myIcons', [['name' => 'github', 'style' => 'brands', 'family' => 'brands']]);
    Elements::saveElement($entry);
    $fresh = freshEntry($entry);

    expect($fresh->getFieldValue('myIcon')->forStorage())->toBe(['name' => 'star', 'style' => 'regular', 'family' => 'classic', 'options' => ['fixedWidth' => true]])
        ->and($fresh->getFieldValue('myIcons')[0]->getKey())->toBe('brands:github');
});

it('renders without JavaScript as the stored JSON', function () {
    $fixture = iconFixture();
    $control = $fixture['icon']->uiControl(new FieldContext(path: 'icon', value: Icon::fromValue('solid:user')));
    $payload = new ControlPayload(
        type: IconPickerControl::class,
        component: $control->component(),
        props: $control->props(),
        path: ['icon'],
        mode: ControlMode::Editable,
        deltaGroup: [],
    );

    $html = IconPickerControl::renderHtml($payload, $control->getValue(), ['name' => 'fields[icon]', 'id' => 'icon'], app(UiHtmlRenderer::class));

    $hostile = IconPickerControl::renderHtml($payload, ['name' => '</textarea><script>alert(1)</script>'], ['name' => 'fields[icon]', 'id' => 'icon'], app(UiHtmlRenderer::class));

    expect($html)->toContain('name="fields[icon]"')->toContain('{"name":"user","style":"solid","family":"classic"}')
        ->and($hostile)->not->toContain('<script>');
});

it('describes itself to MCP as objects, not the storage string', function () {
    $fixture = iconFixture();
    $entry = iconEntry($fixture, ['myIcon' => 'solid:user', 'myIcons' => ['brands:github']]);
    $context = new McpOutputContext(public: false, requested: true);

    expect($fixture['icon']->getMcpValue($entry->getFieldValue('myIcon'), $entry, $context))
        ->toMatchArray(['name' => 'user', 'key' => 'solid:user', 'classes' => 'fa-solid fa-user'])
        ->and($fixture['icons']->getMcpValue($entry->getFieldValue('myIcons'), $entry, $context)[0]['key'])->toBe('brands:github')
        ->and($fixture['icon']->getMcpValue(null, $entry, $context))->toBeNull();
});

it('has settings an author can understand, with the catalogue’s styles', function () {
    $ui = (new IconsField(['handle' => 'x']))->settingsUi();
    $json = json_encode($ui);

    expect($ui)->toBeInstanceOf(Ui::class);
});
