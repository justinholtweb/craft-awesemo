<?php

declare(strict_types=1);

use CraftCms\Ckeditor\Support\CkeditorAssets;
use JustinHoltWeb\Awesemo\RichText\CkeditorIntegration;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

it('keeps the editor’s icon markup through CKEditor’s HTML sanitizer, and nothing more', function () {
    $sanitizer = new HtmlSanitizer(CkeditorIntegration::allowIconMarkup((new HtmlSanitizerConfig)->allowSafeElements()));

    $kept = $sanitizer->sanitize('<p>Call <i class="fa-solid fa-phone" data-awesemo="solid:phone" aria-hidden="true"></i> us</p>');
    $span = $sanitizer->sanitize('<span class="fa-brands fa-github" data-awesemo="brands:github" aria-hidden="true"></span>');
    $hostile = $sanitizer->sanitize('<i class="fa-solid fa-user" data-awesemo="solid:user" onmouseover="alert(1)" style="background:red"></i>');

    expect($kept)->toContain('data-awesemo="solid:phone"')->toContain('aria-hidden="true"')->toContain('class="fa-solid fa-phone"')
        ->and($span)->toContain('data-awesemo="brands:github"')
        ->and($hostile)->toContain('data-awesemo="solid:user"')->not->toContain('onmouseover')->not->toContain('style=');
});

it('leaves the elements’ other allowed attributes alone', function () {
    // An element already allowed keeps what it had: allowElement() would replace its attributes.
    $base = (new HtmlSanitizerConfig)->allowElement('span', ['class', 'title']);
    $sanitizer = new HtmlSanitizer(CkeditorIntegration::allowIconMarkup($base));

    expect($sanitizer->sanitize('<span title="Hi" class="x" data-awesemo="solid:user"></span>'))
        ->toContain('title="Hi"')->toContain('data-awesemo="solid:user"');
});

it('registers the icon button with CKEditor', function () {
    $packages = app(CkeditorAssets::class)->getPackages();
    $package = $packages[CkeditorIntegration::PACKAGE] ?? null;

    expect($package)->not->toBeNull()
        ->and($package->pluginNames)->toBe([CkeditorIntegration::PLUGIN_NAME])
        ->and($package->toolbarItems)->toBe([CkeditorIntegration::TOOLBAR_ITEM])
        ->and($package->url)->toContain('modules/ckeditor-awesemo.js');
})->skip(! CkeditorIntegration::available(), 'CKEditor isn’t installed in this environment.');

it('does nothing without CKEditor', function () {
    (new CkeditorIntegration)->boot();

    expect(true)->toBeTrue();
})->skip(CkeditorIntegration::available(), 'CKEditor is installed.');
