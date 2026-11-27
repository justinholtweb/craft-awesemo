<?php

declare(strict_types=1);

use JustinHoltWeb\Awesemo\Services\Icons;

it('gives a bare name the default style, and keeps an explicit one', function () {
    $icons = awesemo()->icons;

    expect($icons->resolve('user')?->getKey())->toBe('solid:user')
        ->and($icons->resolve('fa-regular fa-user')?->getKey())->toBe('regular:user');
});

it('downgrades a style the icon does not come in rather than leave it broken', function () {
    expect(awesemo()->icons->resolve('fa-regular fa-github')?->getKey())->toBe('brands:github');
});

it('resolves brands to one key whichever way they are written', function () {
    $keys = array_map(fn ($w) => awesemo()->icons->resolve($w)?->getKey(), ['fab fa-github', 'fa-brands fa-github', 'brands:github', 'github']);

    expect(array_unique($keys))->toBe(['brands:github']);
});

it('follows aliases and Font Awesome 4 names', function () {
    $icons = awesemo()->icons;

    expect($icons->resolve('coffee')?->name)->not->toBe('coffee')->not->toBeNull()
        ->and($icons->resolve('fa fa-thumbs-o-up')?->getKey())->toBe('regular:thumbs-up');
});

it('lets legacy resolution be switched off', function () {
    awesemo()->getSettings()->resolveLegacyNames = false;

    expect((new Icons)->resolve('fa fa-thumbs-o-up'))->toBeNull();
});

it('resolves a name that does not exist to nothing, or to the fallback', function () {
    $plugin = awesemo();

    expect($plugin->icons->resolve('definitely-not-an-icon-'.uniqid()))->toBeNull();

    $plugin->getSettings()->fallbackIcon = 'solid:circle-question';
    expect((new Icons)->resolve('still-not-an-icon-'.uniqid())?->getKey())->toBe('solid:circle-question');

    // A mistyped fallback cannot recurse.
    $plugin->getSettings()->fallbackIcon = 'not-an-icon-either-'.uniqid();
    expect((new Icons)->resolve('nor-is-this-'.uniqid()))->toBeNull();
});

it('answers exists() without a fallback confusing it', function () {
    $plugin = awesemo();
    $plugin->getSettings()->fallbackIcon = 'solid:circle-question';

    expect($plugin->icons->exists('user'))->toBeTrue()
        ->and((new Icons)->exists('nope-'.uniqid()))->toBeFalse();
});
