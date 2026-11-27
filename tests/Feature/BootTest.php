<?php

declare(strict_types=1);

use JustinHoltWeb\Awesemo\Plugin;
use JustinHoltWeb\Awesemo\Services\Catalog;

it('boots and installs', function () {
    expect(Plugin::getInstance())->toBeInstanceOf(Plugin::class)
        ->and(Plugin::getInstance()->catalog)->toBeInstanceOf(Catalog::class);
});
