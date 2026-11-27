<?php

declare(strict_types=1);

use CraftCms\Cms\Edition;
use CraftCms\Cms\Entry\Data\EntryType;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\FieldLayout\FieldLayout;
use CraftCms\Cms\FieldLayout\LayoutElements\CustomField;
use CraftCms\Cms\FieldLayout\LayoutElements\TitleField;
use CraftCms\Cms\Section\Data\Section;
use CraftCms\Cms\Section\Data\SectionSiteSettings;
use CraftCms\Cms\Section\Enums\SectionType;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Facades\EntryTypes;
use CraftCms\Cms\Support\Facades\Fields;
use CraftCms\Cms\Support\Facades\Sections;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Facades\UserPermissions;
use CraftCms\Cms\User\Elements\User;
use JustinHoltWeb\Awesemo\Fields\IconField;
use JustinHoltWeb\Awesemo\Fields\IconsField;

/**
 * A channel whose entry type carries one Icon field (`myIcon`) and one Icons field (`myIcons`) — `icon` is a reserved handle, for
 * the field, GraphQL and MCP tests. Built inside each test's transaction, so it's rolled back.
 *
 * @param  array<string, mixed>  $iconSettings
 * @param  array<string, mixed>  $iconsSettings
 * @return array{section: Section, entryType: EntryType, icon: IconField, icons: IconsField}
 */
function iconFixture(array $iconSettings = [], array $iconsSettings = []): array
{
    $fail = static fn (string $what, mixed $model) => throw new RuntimeException($what.': '.json_encode(
        is_object($model) && method_exists($model, 'errors') ? $model->errors()->all() : $model,
    ));

    $icon = Fields::createField(['type' => IconField::class, 'name' => 'Icon', 'handle' => 'myIcon'] + $iconSettings);
    Fields::saveField($icon) || $fail('icon field', $icon);

    $icons = Fields::createField(['type' => IconsField::class, 'name' => 'Icons', 'handle' => 'myIcons'] + $iconsSettings);
    Fields::saveField($icons) || $fail('icons field', $icons);

    $entryType = new EntryType(['name' => 'Iconic', 'handle' => 'iconic']);
    $entryType->setFieldLayout(FieldLayout::createFromConfig(['type' => Entry::class, 'tabs' => [['name' => 'Content', 'elements' => [
        ['type' => TitleField::class],
        ['type' => CustomField::class, 'fieldUid' => $icon->uid],
        ['type' => CustomField::class, 'fieldUid' => $icons->uid],
    ]]]]));
    EntryTypes::saveEntryType($entryType) || $fail('entry type', $entryType);
    $entryType = EntryTypes::getEntryTypeByHandle('iconic');

    $section = new Section(['name' => 'Iconic', 'handle' => 'iconic', 'type' => SectionType::Channel]);
    $siteSettings = new SectionSiteSettings;
    $siteSettings->siteId = Sites::getPrimarySite()->id;
    $siteSettings->hasUrls = false;
    $siteSettings->enabledByDefault = true;
    $section->setSiteSettings([$siteSettings->siteId => $siteSettings]);
    $section->setEntryTypes([$entryType]);
    Sections::saveSection($section) || $fail('section', $section);

    /** @var IconField $icon */
    $icon = Fields::getFieldByHandle('myIcon');
    /** @var IconsField $icons */
    $icons = Fields::getFieldByHandle('myIcons');

    return ['section' => Sections::getSectionByHandle('iconic'), 'entryType' => $entryType, 'icon' => $icon, 'icons' => $icons];
}

/** @param  array<string, mixed>  $values */
function iconEntry(array $fixture, array $values = [], string $title = 'Icons'): Entry
{
    $entry = new Entry(['sectionId' => $fixture['section']->id, 'typeId' => $fixture['entryType']->id]);
    $entry->title = $title;
    $entry->setAuthorIds([testUser('awesemo-author', admin: true)->id]);
    $entry->setFieldValues($values);

    if (! Elements::saveElement($entry)) {
        throw new RuntimeException('entry: '.json_encode($entry->errors()->all()));
    }

    return $entry;
}

function freshEntry(Entry $entry): Entry
{
    return Entry::find()->id($entry->id)->status(null)->one();
}

/**
 * A user, made once per test. Admins can do anything; anyone else gets exactly `$permissions`.
 *
 * @param  list<string>  $permissions
 */
function testUser(string $username, bool $admin = false, array $permissions = []): User
{
    $user = User::find()->username($username)->status(null)->one();

    if ($user instanceof User) {
        return $user;
    }

    $user = new User;
    $user->username = $username;
    $user->email = $username.'@awesemo.test';
    $user->admin = $admin;
    $user->active = true;
    $user->pending = false;

    if (! Elements::saveElement($user)) {
        throw new RuntimeException('user: '.json_encode($user->errors()->all()));
    }

    if (! $admin) {
        // Per-user permissions are a Pro feature.
        Edition::set(Edition::Pro);
        UserPermissions::saveUserPermissions($user->id, $permissions);
    }

    return $user;
}
