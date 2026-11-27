<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Tests;

use CraftCms\Cms\Edition;
use CraftCms\Cms\Plugin\Testing\PluginTestCase;
use Override;

abstract class TestCase extends PluginTestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        // Solo allows one user account, and the permission tests need a second.
        Edition::set(Edition::Team);
    }
}
