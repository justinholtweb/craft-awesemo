<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Console\Commands;

use CraftCms\Cms\Console\CraftCommand;
use Illuminate\Console\Command;
use JustinHoltWeb\Awesemo\Plugin;
use Override;
use Throwable;

/**
 * Builds the icon catalogue for the configured source: run it after a version bump, and the site
 * knows what icons exist again. `--if-stale` is what the scheduler runs weekly.
 */
class CatalogBuildCommand extends Command
{
    use CraftCommand;

    #[Override]
    protected $signature = 'awesemo:catalog:build
        {--force : Rebuild even when a catalogue for this source already exists}
        {--if-stale : Only rebuild when the catalogue is missing or older than the “stale after” setting}';

    #[Override]
    protected $description = 'Downloads the icon list for the configured Font Awesome source and writes the catalogue.';

    #[Override]
    protected $aliases = ['awesemo/catalog/build'];

    public function handle(): int
    {
        $plugin = Plugin::getInstance();
        $source = $plugin->sources->getSource();
        $force = (bool) $this->option('force');

        if ($this->option('if-stale')) {
            $info = $plugin->catalog->info();
            $maxAge = $plugin->getSettings()->catalogMaxAge;
            $fresh = $info['built'] && ($maxAge === 0 || (time() - (int) $info['builtAt']) < $maxAge);

            if ($fresh) {
                $this->line('The catalogue is fresh — nothing to do.');

                return self::SUCCESS;
            }

            $force = true;
        }

        $this->line("Source: {$source->label}");

        try {
            $result = $plugin->catalog->build(null, $force);
        } catch (Throwable $e) {
            $this->error('Failed: '.$e->getMessage());

            return self::FAILURE;
        }

        if ($result['skipped'] ?? false) {
            $this->warn('Already built — pass --force to rebuild.');

            return self::SUCCESS;
        }

        $this->info(sprintf(
            'Catalogued %d icons from Font Awesome %s (%d aliases, %d legacy shims, %s path data).',
            $result['icons'],
            $result['version'],
            $result['aliases'],
            $result['shims'],
            $result['hasPaths'] ? 'with' : 'no',
        ));

        return self::SUCCESS;
    }
}
