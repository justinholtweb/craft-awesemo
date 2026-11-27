<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Jobs;

use CraftCms\Cms\Queue\Job;
use JustinHoltWeb\Awesemo\Plugin;
use Override;

use function CraftCms\Cms\t;

/**
 * Scans templates and element content for icons off the request, and optionally rebuilds the
 * subset sprite from the result — a large site's content table is more than a CP request should
 * read in one go.
 */
class ScanUsage extends Job
{
    public int $timeout = 1800;

    public int $tries = 1;

    public function __construct(public bool $buildSprite = false)
    {
        parent::__construct();
    }

    public function handle(): void
    {
        $plugin = Plugin::getInstance();

        $this->setProgress(5, t('Scanning templates and content', category: 'awesemo'));
        $plugin->usage->scan();

        if ($this->buildSprite) {
            $this->setProgress(80, t('Building the sprite', category: 'awesemo'));
            $plugin->svg->buildSprite();
        }

        $this->setProgress(100);
    }

    #[Override]
    protected function defaultDescription(): string
    {
        return t('Scanning for Font Awesome icons', category: 'awesemo');
    }
}
