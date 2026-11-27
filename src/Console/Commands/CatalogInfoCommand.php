<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Console\Commands;

use CraftCms\Cms\Console\CraftCommand;
use Illuminate\Console\Command;
use JustinHoltWeb\Awesemo\Plugin;
use Override;

/**
 * What is in the catalogue right now, and which Font Awesome is live.
 */
class CatalogInfoCommand extends Command
{
    use CraftCommand;

    #[Override]
    protected $signature = 'awesemo:catalog:info';

    #[Override]
    protected $description = 'Shows the Font Awesome source, the version live, and what the catalogue holds.';

    #[Override]
    protected $aliases = ['awesemo/catalog/info'];

    public function handle(): int
    {
        $plugin = Plugin::getInstance();
        $info = $plugin->catalog->info();
        $source = $plugin->sources->getSource();

        $rows = [
            ['Source', $source->label],
            ['Version asked for', $source->requestedVersion],
            ['Version live', $info['version'] ?: $source->version],
            ['Catalogue', $info['built'] ? 'built '.date('Y-m-d H:i', (int) $info['builtAt']) : 'not built'],
            ['Icons', (string) $info['icons']],
            ['Aliases', (string) $info['aliases']],
            ['Legacy shims', (string) $info['shims']],
            ['Style data', $info['built'] ? ($info['hasStyleData'] ? 'from metadata' : 'inferred from CSS') : '—'],
            ['SVG path data', $info['hasPaths'] ? 'yes' : 'no'],
            ['Built from', $info['from'] ?: '—'],
            ['Render mode', $plugin->getSettings()->mode],
            ['Delivery', $plugin->getSettings()->delivery],
        ];

        foreach ($rows as [$label, $value]) {
            $this->line(str_pad($label, 20).$value);
        }

        foreach ($source->notes as $note) {
            $this->newLine();
            $this->warn('Note: '.$note);
        }

        return self::SUCCESS;
    }
}
