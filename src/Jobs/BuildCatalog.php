<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Jobs;

use CraftCms\Cms\Queue\Job;
use JustinHoltWeb\Awesemo\Plugin;
use Override;

use function CraftCms\Cms\t;

/**
 * Builds the catalogue off the request: a Pro package's metadata is tens of megabytes, which is
 * more than a CP request should wait on.
 */
class BuildCatalog extends Job
{
    public int $timeout = 600;

    public int $tries = 1;

    public function __construct(public bool $force = true)
    {
        parent::__construct();
    }

    public function handle(): void
    {
        $this->setProgress(5, t('Downloading Font Awesome’s metadata', category: 'awesemo'));
        Plugin::getInstance()->catalog->build(null, $this->force);
        $this->setProgress(100);
    }

    #[Override]
    protected function defaultDescription(): string
    {
        return t('Building the Font Awesome catalogue', category: 'awesemo');
    }
}
