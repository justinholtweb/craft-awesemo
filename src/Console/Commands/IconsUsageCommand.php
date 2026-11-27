<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Console\Commands;

use CraftCms\Cms\Console\CraftCommand;
use Illuminate\Console\Command;
use JustinHoltWeb\Awesemo\Plugin;
use Override;

/**
 * Finds every icon the site references, in templates and in content.
 */
class IconsUsageCommand extends Command
{
    use CraftCommand;

    #[Override]
    protected $signature = 'awesemo:icons:usage';

    #[Override]
    protected $description = 'Scans templates and element content for Font Awesome icons and saves the result.';

    #[Override]
    protected $aliases = ['awesemo/icons/usage'];

    public function handle(): int
    {
        $result = Plugin::getInstance()->usage->scan();

        $this->info(sprintf(
            '%d icons across %d templates and %d content rows.',
            count($result['icons']),
            $result['templates'],
            $result['elements'],
        ));

        if ($result['unknown']) {
            $this->newLine();
            $this->warn('Names that do not resolve to anything:');

            foreach ($result['unknown'] as $name) {
                $this->line('  '.$name);
            }
        }

        return self::SUCCESS;
    }
}
