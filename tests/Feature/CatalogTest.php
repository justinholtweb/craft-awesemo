<?php

declare(strict_types=1);

use CraftCms\Cms\Support\Json;
use Illuminate\Support\Facades\Event;
use JustinHoltWeb\Awesemo\Events\CatalogBuilt;

it('builds a catalogue for the current source, from the real CDN', function () {
    expect(awesemo()->catalog->info()['icons'])->toBeGreaterThan(500);
});

it('keeps the runtime index small enough to read on every page view', function () {
    // Three artifacts rest on this: the file every render touches stays an order of magnitude
    // smaller than the path data.
    $catalog = awesemo()->catalog;

    expect(filesize($catalog->filePath('runtime')))->toBeLessThan(250000)
        ->and(filesize($catalog->filePath('paths')))->toBeGreaterThan(filesize($catalog->filePath('runtime')) * 4);
});

it('resolves a version range to a concrete release', function () {
    expect(awesemo()->catalog->info()['version'])->toMatch('/^\d+\.\d+\.\d+$/');
});

it('reads styles from metadata rather than guessing', function () {
    $catalog = awesemo()->catalog;

    expect($catalog->getHasStyleData())->toBeTrue()
        ->and($catalog->styles())->toContain('solid', 'regular', 'brands')
        ->and($catalog->stylesFor('user'))->toContain('solid', 'regular')
        ->and($catalog->stylesFor('github'))->toBe(['brands']);
});

it('picks categories up from categories.yml', function () {
    $catalog = awesemo()->catalog;

    expect(count($catalog->categories()))->toBeGreaterThan(20)
        ->and($catalog->definition('user')?->categories)->not->toBeEmpty();
});

it('ranks an exact name first and finds icons by Font Awesome’s own terms', function () {
    $catalog = awesemo()->catalog;
    $coffee = array_map(fn ($d) => $d->name, $catalog->search('coffee', [], 10)['icons']);

    expect($catalog->search('user', [], 5)['icons'][0]->name)->toBe('user')
        ->and($coffee)->toContain('mug-saucer');
});

it('filters by style', function () {
    $icons = awesemo()->catalog->search('', ['style' => 'brands'], 50)['icons'];

    expect($icons)->not->toBeEmpty();

    foreach ($icons as $definition) {
        expect($definition->hasStyle('brands'))->toBeTrue();
    }
});

it('falls back to parsing CSS', function () {
    $parsed = awesemo()->catalog->parseCss('.fa-user:before{content:"\f007"}.fa-house::before,.fa-home::before{content:"\f015"}', 'fixture.css');

    expect($parsed['icons'])->toHaveKeys(['user', 'house', 'home'])
        ->and($parsed['icons']['user']->unicode)->toBe('f007');
});

it('keeps free styles from metadata and drops Pro ones, path data included', function () {
    $json = Json::encode([
        'widget' => [
            'label' => 'Widget',
            'unicode' => 'f000',
            'search' => ['terms' => ['gizmo']],
            'familyStylesByLicense' => [
                'free' => [['family' => 'classic', 'style' => 'solid']],
                'pro' => [['family' => 'classic', 'style' => 'thin'], ['family' => 'sharp', 'style' => 'solid']],
            ],
            'aliases' => ['names' => ['gadget']],
            'svgs' => ['classic' => [
                'solid' => ['width' => 512, 'height' => 512, 'path' => 'M0 0h512v512H0z'],
                'thin' => ['width' => 512, 'height' => 512, 'path' => 'M1 1'],
            ]],
        ],
    ]);

    $parsed = awesemo()->catalog->parseMetadata($json, 'fixture.json');
    $widget = $parsed['icons']['widget'];

    expect($widget->styles)->toBe(['solid'])
        ->and($widget->terms)->toBe(['gizmo'])
        ->and($parsed['aliases']['gadget'] ?? null)->toBe('widget')
        ->and($parsed['paths'])->toHaveKey('solid:widget')
        ->and($parsed['paths'])->not->toHaveKey('thin:widget');
});

it('dispatches CatalogBuilt after a build, to anyone listening', function () {
    awesemo();
    $seen = null;
    Event::listen(CatalogBuilt::class, function (CatalogBuilt $event) use (&$seen) {
        $seen = $event;
    });

    awesemo()->catalog->build(null, true);

    expect($seen)->toBeInstanceOf(CatalogBuilt::class)
        ->and($seen->summary['icons'])->toBeGreaterThan(500);
});
