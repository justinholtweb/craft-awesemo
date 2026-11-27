<?php

declare(strict_types=1);

use CraftCms\Cms\Support\Facades\HtmlStack;
use JustinHoltWeb\Awesemo\Models\Settings;

it('resolves the source to a real stylesheet URL', function () {
    $source = awesemo()->sources->getSource(true);

    expect($source->cssUrls)->toHaveCount(1)
        ->and($source->cssUrls[0])->toContain('fontawesome-free@6.');
});

it('always includes the base stylesheet in a subset', function () {
    $plugin = awesemo();
    $settings = $plugin->getSettings();
    $settings->cssFiles = ['solid', 'brands'];

    $files = array_map(basename(...), $plugin->sources->forSettings($settings)->cssUrls);

    expect($files[0])->toBe('fontawesome.min.css')->and($files)->toHaveCount(3);
});

it('delivers a kit as a script, not a stylesheet', function () {
    $plugin = awesemo();
    $settings = $plugin->getSettings();
    $settings->source = Settings::SOURCE_KIT;
    $settings->kitCode = 'abc123def4';
    $source = $plugin->sources->forSettings($settings);

    expect($source->cssUrls)->toBe([])
        ->and($source->jsUrls)->toBe(['https://kit.fontawesome.com/abc123def4.js']);
});

it('falls back from cdnjs with a range rather than serving a 404', function () {
    $plugin = awesemo();
    $settings = $plugin->getSettings();
    $settings->cdnProvider = 'cdnjs';
    $settings->version = '7';
    $source = $plugin->sources->forSettings($settings);

    expect($source->cssUrls[0] ?? '')->toContain('jsdelivr')->and($source->notes)->not->toBeEmpty();
});

it('delivers nothing for “none” but still knows where the icons are, and the CP still gets a copy', function () {
    $plugin = awesemo();
    $settings = $plugin->getSettings();
    $settings->source = Settings::SOURCE_NONE;
    $source = $plugin->sources->forSettings($settings);

    expect($source->cssUrls)->toBe([])
        ->and($source->metadataUrls)->not->toBeEmpty()
        ->and($source->getIsDelivering())->toBeFalse()
        ->and($source->getCpCssUrls())->toHaveCount(1);
});

it('strips other copies of Font Awesome and never its own', function () {
    $delivery = awesemo()->delivery;
    $ours = awesemo()->sources->getSource(true)->cssUrls[0];

    $html = '<head><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">'
        .'<link rel="stylesheet" href="/assets/site.css"></head>';
    $kit = '<script src="https://kit.fontawesome.com/somebodyelse.js" crossorigin="anonymous"></script><script src="/app.js"></script>';

    expect($delivery->dedupe($html))->not->toContain('font-awesome/5.15.4')->toContain('/assets/site.css')
        ->and($delivery->dedupe($kit))->not->toContain('somebodyelse')->toContain('/app.js')
        ->and($delivery->dedupe('<link rel="preload" as="style" href="https://use.fontawesome.com/releases/v5.0.13/css/all.css">'))->toBe('')
        ->and($delivery->dedupe('<link rel="stylesheet" href="'.$ours.'">'))->toBe('<link rel="stylesheet" href="'.$ours.'">');
});

it('counts foreign copies without changing anything', function () {
    expect(awesemo()->delivery->countForeign('<link rel="stylesheet" href="https://example.com/font-awesome.css"><link rel="stylesheet" href="/site.css">'))->toBe(1);
});

it('produces head tags a template can print', function () {
    expect((string) awesemo()->delivery->headHtml())->toContain('rel="stylesheet"', 'fontawesome-free@', 'rel="preconnect"');
});

it('registers the stylesheet with Craft’s HtmlStack, once', function () {
    $plugin = awesemo();
    $plugin->delivery->register();
    $plugin->delivery->register();
    $head = HtmlStack::headHtml();

    expect(substr_count($head, 'fontawesome-free@'))->toBe(1)
        ->and($head)->toContain('rel="preconnect"');
});

it('adds the runtime CSS in SVG mode when no Font Awesome stylesheet is delivered', function () {
    $plugin = awesemo();
    $plugin->getSettings()->mode = Settings::MODE_SVG;
    $plugin->getSettings()->source = Settings::SOURCE_NONE;
    $plugin->sources->getSource(true);
    $plugin->delivery->register();

    expect(HtmlStack::headHtml())->toContain('css/awesemo.css');
});
