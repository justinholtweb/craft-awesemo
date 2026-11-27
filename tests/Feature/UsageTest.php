<?php

declare(strict_types=1);

it('finds class markup, Twig calls and stored field values', function () {
    $usage = awesemo()->usage;

    expect($usage->namesIn('<i class="fa-solid fa-user"></i> and <i class="fab fa-github"></i>'))->toHaveKeys(['fa-solid fa-user', 'fab fa-github'])
        ->and($usage->namesIn("{{ awesemo('brands:github') }} {{ 'user'|awesemo }}"))->toHaveKeys(['brands:github', 'user'])
        ->and($usage->namesIn('{"someField":"{\"name\":\"star\",\"style\":\"solid\",\"family\":\"classic\"}"}'))->toHaveKey('solid:star');
});

it('writes a scan the sprite builder can read', function () {
    $result = awesemo()->usage->scan();

    expect($result['icons'])->toBeArray()
        ->and(awesemo()->usage->cached())->toBeArray()
        ->and(awesemo()->usage->cachedKeys())->toBeArray();
});
