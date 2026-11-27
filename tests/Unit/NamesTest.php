<?php

declare(strict_types=1);

use JustinHoltWeb\Awesemo\Helpers\Names;

it('parses every spelling anyone writes', function (string $input, array $expected) {
    $parsed = Names::parse($input);

    expect([$parsed['family'] ?? 'classic', $parsed['style'], $parsed['name']])->toBe($expected);
})->with([
    ['user', ['classic', null, 'user']],
    ['fa-user', ['classic', null, 'user']],
    ['fa fa-user', ['classic', null, 'user']],
    ['fas fa-user', ['classic', 'solid', 'user']],
    ['far fa-user', ['classic', 'regular', 'user']],
    ['fa-solid fa-user', ['classic', 'solid', 'user']],
    ['fa-regular fa-user', ['classic', 'regular', 'user']],
    ['fab fa-github', ['brands', 'brands', 'github']],
    ['fa-brands fa-github', ['brands', 'brands', 'github']],
    ['fa-sharp fa-regular fa-bell', ['sharp', 'regular', 'bell']],
    ['solid:user', ['classic', 'solid', 'user']],
    ['brands:github', ['brands', 'brands', 'github']],
    ['sharp-solid:bell', ['sharp', 'solid', 'bell']],
    ['fass fa-bell', ['sharp', 'solid', 'bell']],
]);

it('does not mistake modifier classes for the name', function () {
    expect(Names::parse('fa-solid fa-fw fa-2x fa-spin fa-user')['name'])->toBe('user');
});

it('spells classes for the major version', function (int $major, string $family, string $style, array $expected) {
    expect(Names::styleClasses($major, $family, $style))->toBe($expected);
})->with([
    [4, 'classic', 'solid', ['fa']],
    [5, 'classic', 'solid', ['fas']],
    [5, 'brands', 'brands', ['fab']],
    [6, 'classic', 'solid', ['fa-solid']],
    [6, 'brands', 'brands', ['fa-brands']],
    [6, 'sharp', 'regular', ['fa-sharp', 'fa-regular']],
    [7, 'duotone', 'solid', ['fa-duotone', 'fa-solid']],
]);
