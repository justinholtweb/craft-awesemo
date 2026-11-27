<?php

declare(strict_types=1);

use JustinHoltWeb\Awesemo\Models\CustomIcon;

function customIcon(string $name, string $svg = '<svg viewBox="0 0 100 100"><path d="M10 10h80v80H10z"/></svg>'): CustomIcon
{
    $icon = new CustomIcon;
    $icon->setName($name);
    $parsed = awesemo()->customIcons->parseSvg($svg);
    $icon->width = $parsed['width'];
    $icon->height = $parsed['height'];
    $icon->body = $parsed['body'];

    return $icon;
}

it('sanitises an SVG on the way in', function () {
    $parsed = awesemo()->customIcons->parseSvg('<svg viewBox="0 0 24 24" onload="alert(1)"><script>alert(2)</script><path fill="#f00" d="M1 1h2v2H1z"/><a href="https://evil.test"><circle cx="5" cy="5" r="2"/></a></svg>');

    expect($parsed['body'])->toContain('<path')
        ->not->toContain('script')->not->toContain('onload')->not->toContain('evil.test')->not->toContain('#f00');
});

it('reads the size from the viewBox, or from width and height', function () {
    $customIcons = awesemo()->customIcons;
    $viewBox = $customIcons->parseSvg('<svg viewBox="0 0 640 480"><path d="M0 0h1v1H0z"/></svg>');
    $sized = $customIcons->parseSvg('<svg width="32" height="16"><path d="M0 0h1v1H0z"/></svg>');

    expect([$viewBox['width'], $viewBox['height']])->toBe([640, 480])
        ->and([$sized['width'], $sized['height']])->toBe([32, 16]);
});

it('refuses something that is not an SVG', function () {
    awesemo()->customIcons->parseSvg('<p>hello</p>');
})->throws(RuntimeException::class, 'That is not an SVG.');

it('saves a custom icon that renders as SVG even in web-font mode and searches beside Font Awesome’s', function () {
    $plugin = awesemo();
    $icon = customIcon('awesemo-test-mark');
    $icon->label = 'Test Mark';
    $icon->setKeywords('logo, mark');

    expect($plugin->customIcons->save($icon))->toBeTrue()
        ->and($icon->id)->toBeInt()
        ->and($plugin->customIcons->find('awesemo-test-mark'))->not->toBeNull()
        ->and((string) $plugin->icons->render('custom:awesemo-test-mark', ['mode' => 'webfont']))->toStartWith('<svg')->toContain('M10 10h80v80H10z')
        ->and(array_map(fn ($d) => $d->name, $plugin->icons->search('awesemo-test-mark')['icons']))->toContain('awesemo-test-mark');

    expect($plugin->customIcons->delete($icon->id))->toBeTrue()
        ->and($plugin->customIcons->find('awesemo-test-mark'))->toBeNull();
});

it('never lets an upload shadow a Font Awesome icon of the same name', function () {
    $plugin = awesemo();
    $plugin->customIcons->save(customIcon('user', '<svg viewBox="0 0 10 10"><path d="M0 0h10v10H0z"/></svg>'));

    expect($plugin->icons->resolve('user')?->getKey())->toBe('solid:user')
        ->and($plugin->icons->resolve('custom:user')?->getKey())->toBe('custom:user');
});

it('refuses two custom icons with one name, and a name that is not a name', function () {
    $customIcons = awesemo()->customIcons;
    expect($customIcons->save(customIcon('awesemo-dupe')))->toBeTrue();

    $dupe = customIcon('awesemo-dupe');
    expect($customIcons->save($dupe))->toBeFalse()
        ->and($dupe->getErrors('name'))->not->toBeEmpty();

    $bad = customIcon('ok');
    $bad->name = 'Not A Name!';
    expect($customIcons->save($bad))->toBeFalse();
});
