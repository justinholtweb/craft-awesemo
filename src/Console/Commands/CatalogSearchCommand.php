<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Console\Commands;

use CraftCms\Cms\Console\CraftCommand;
use Illuminate\Console\Command;
use JustinHoltWeb\Awesemo\Plugin;
use Override;

/**
 * Looks an icon up the way the picker would.
 */
class CatalogSearchCommand extends Command
{
    use CraftCommand;

    #[Override]
    protected $signature = 'awesemo:catalog:search
        {query? : A name, a word from the label, or a concept}
        {--style= : Only icons in this style}
        {--limit=25 : How many to show}';

    #[Override]
    protected $description = 'Searches the icon catalogue and the site’s uploaded icons.';

    #[Override]
    protected $aliases = ['awesemo/catalog/search'];

    public function handle(): int
    {
        $filters = array_filter(['style' => $this->option('style')]);
        $limit = max(1, min(500, (int) $this->option('limit')));
        $results = Plugin::getInstance()->icons->search((string) $this->argument('query'), $filters, $limit);

        if (! $results['icons']) {
            $this->warn('Nothing matched.');

            return self::SUCCESS;
        }

        foreach ($results['icons'] as $definition) {
            $this->line(sprintf('%-32s %-28s %s', $definition->name, implode(', ', $definition->styles), $definition->getLabel()));
        }

        $this->newLine();
        $this->line(sprintf('%d of %d shown.', count($results['icons']), $results['total']));

        return self::SUCCESS;
    }
}
