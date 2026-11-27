<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Console\Commands;

use CraftCms\Cms\Console\CraftCommand;
use Illuminate\Console\Command;
use JustinHoltWeb\Awesemo\Plugin;
use Override;

/**
 * Builds the subset sprite from the last usage scan.
 */
class IconsSpriteCommand extends Command
{
    use CraftCommand;

    #[Override]
    protected $signature = 'awesemo:icons:sprite';

    #[Override]
    protected $description = 'Builds the SVG sprite of every icon the last usage scan found.';

    #[Override]
    protected $aliases = ['awesemo/icons/sprite'];

    public function handle(): int
    {
        $result = Plugin::getInstance()->svg->buildSprite();

        if ($result['icons'] === 0) {
            $this->error('Nothing to put in a sprite — run awesemo:icons:usage first.');

            return self::FAILURE;
        }

        $this->info(sprintf('Sprite: %d icons, %d bytes → %s', $result['icons'], $result['bytes'], $result['path']));

        if ($result['missing']) {
            $this->warn('No path data for: '.implode(', ', array_slice($result['missing'], 0, 20)));
        }

        return self::SUCCESS;
    }
}
