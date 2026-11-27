<?php

declare(strict_types=1);

use CraftCms\Cms\Cp\Data\NavItem;
use JustinHoltWeb\Awesemo\Models\Settings;
use JustinHoltWeb\Awesemo\Plugin;

function navItem(): NavItem
{
    return (new NavItem)->label('Awesemo')->icon('default-icon');
}

it('stores blank sidebar settings as null and changes nothing', function () {
    $settings = new Settings(['navLabel' => '  ', 'navIcon' => '', 'navIconSvg' => "\n"]);
    $settings->validate();
    $item = Plugin::getInstance()->customiseNavItem(navItem(), $settings);

    expect([$settings->navLabel, $settings->navIcon, $settings->navIconSvg])->toBe([null, null, null])
        ->and($item->toArray()['label'] ?? null)->toBe('Awesemo');
});

it('replaces the label and icon with a Craft icon name', function () {
    $settings = new Settings(['navLabel' => 'Icons', 'navIcon' => 'icons']);
    $item = Plugin::getInstance()->customiseNavItem(navItem(), $settings)->toArray();

    expect($settings->validate(['navLabel', 'navIcon']))->toBeTrue()
        ->and($item['label'])->toBe('Icons')
        ->and($item['icon'])->toBe('icons');
});

it('refuses an icon name Craft does not have, and keeps it out of the nav', function () {
    $settings = new Settings(['navIcon' => 'no-such-icon-anywhere']);
    $item = Plugin::getInstance()->customiseNavItem(navItem(), $settings)->toArray();

    expect($settings->validate(['navIcon']))->toBeFalse()
        ->and($item['icon'])->toBe('default-icon');
});

it('lets pasted SVG win, sanitised every time it is drawn', function () {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><script>alert(1)</script><circle cx="5" cy="5" r="4" onload="alert(2)"/></svg>';
    $settings = new Settings(['navIcon' => 'icons', 'navIconSvg' => $svg]);
    $item = Plugin::getInstance()->customiseNavItem(navItem(), $settings)->toArray();
    $drawn = (string) ($item['iconSvg'] ?? '');

    expect($settings->validate(['navIcon', 'navIconSvg']))->toBeTrue()
        ->and($drawn)->toStartWith('<svg')->toContain('<circle')->not->toContain('<script')->not->toContain('onload');
});

it('refuses text that is not one <svg>, and never reads a path as a file', function (string $bad) {
    $settings = new Settings(['navIconSvg' => $bad]);
    $item = Plugin::getInstance()->customiseNavItem(navItem(), $settings)->toArray();

    expect($settings->validate(['navIconSvg']))->toBeFalse()
        ->and($item['iconSvg'] ?? null)->toBeNull();
})->with(['/etc/passwd', '<div>no</div>', '<svg><g></svg>', '<svg></svg><svg></svg>']);

it('carries the settings through to the real nav item', function () {
    $plugin = Plugin::getInstance();
    $plugin->getSettings()->navLabel = 'Font Awesome';
    $plugin->getSettings()->navIcon = 'icons';

    $item = $plugin->getCpNavItem();
    $array = $item instanceof NavItem ? $item->toArray() : (array) $item;

    expect($array['label'] ?? null)->toBe('Font Awesome')
        ->and($array['icon'] ?? null)->toBe('icons');
});

it('validates versions, kits and the stylesheet list', function () {
    expect((new Settings(['version' => '6.7.2']))->validate(['version']))->toBeTrue()
        ->and((new Settings(['version' => 'six']))->validate(['version']))->toBeFalse()
        ->and((new Settings(['source' => 'kit', 'kitCode' => null]))->validate())->toBeFalse()
        ->and((new Settings(['source' => 'kit', 'kitCode' => 'https://kit.fontawesome.com/x.js']))->validate())->toBeFalse()
        ->and((new Settings(['source' => 'kit', 'kitCode' => 'abc123def4']))->validate())->toBeTrue();

    $settings = new Settings(['cssFiles' => ['solid' => '1', 'brands' => '1', 'regular' => '']]);
    $settings->validate();

    expect($settings->cssFiles)->toBe(['solid', 'brands']);
});

it('refuses a self-hosted path with no css folder', function () {
    $settings = new Settings(['source' => 'local', 'localPath' => sys_get_temp_dir(), 'localUrl' => '/fa']);

    expect($settings->validate())->toBeFalse()
        ->and($settings->getErrors('localPath'))->not->toBeEmpty();
});
