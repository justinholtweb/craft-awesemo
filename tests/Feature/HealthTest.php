<?php

declare(strict_types=1);

use JustinHoltWeb\Awesemo\Models\Settings;

it('reports no missing catalogue or unreachable source when nothing is wrong', function () {
    $keys = array_map(fn ($i) => $i->key, awesemo()->health->check());

    expect($keys)->not->toContain('catalog-missing')->not->toContain('source-unreachable');
});

it('makes a stylesheet subset that misses a used style an error', function () {
    $plugin = awesemo();
    $plugin->getSettings()->cssFiles = ['solid'];
    $plugin->getSettings()->mode = Settings::MODE_WEBFONT;
    $method = new ReflectionMethod($plugin->health, 'checkSubsetCoverage');
    $issue = $method->invoke($plugin->health, ['icons' => ['brands:github' => ['style' => 'brands', 'known' => true]], 'unknown' => []]);

    expect($issue->level)->toBe('error')->and($issue->items)->toBe(['brands']);
});

it('warns when delivery is off with web-font icons', function () {
    $plugin = awesemo();
    $plugin->getSettings()->delivery = Settings::DELIVERY_OFF;
    $plugin->getSettings()->mode = Settings::MODE_WEBFONT;

    expect(array_map(fn ($i) => $i->key, $plugin->health->check()))->toContain('delivery-off');
});

it('says what to do about every problem', function () {
    // At least one problem to look at: web-font icons with nothing delivering the font.
    awesemo()->getSettings()->delivery = Settings::DELIVERY_OFF;
    $problems = array_filter(awesemo()->health->check(), fn ($issue) => $issue->getIsProblem());

    expect($problems)->not->toBeEmpty();

    foreach ($problems as $issue) {
        expect($issue->fix !== '' || $issue->actionUrl !== null)->toBeTrue("{$issue->key} has no fix and no action");
    }
});

it('exits zero from the console when nothing is wrong', function () {
    awesemo();
    $this->artisan('awesemo:health:check')->assertSuccessful();
});
