<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Console\Commands;

use CraftCms\Cms\Console\CraftCommand;
use Illuminate\Console\Command;
use JustinHoltWeb\Awesemo\Plugin;
use Override;

/**
 * Deletes the catalogue for the current source, on disk and in the database.
 */
class CatalogClearCommand extends Command
{
    use CraftCommand;

    #[Override]
    protected $signature = 'awesemo:catalog:clear';

    #[Override]
    protected $description = 'Deletes the icon catalogue for the current Font Awesome source.';

    #[Override]
    protected $aliases = ['awesemo/catalog/clear'];

    public function handle(): int
    {
        Plugin::getInstance()->catalog->clear();
        $this->info('Cleared.');

        return self::SUCCESS;
    }
}
