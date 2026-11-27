<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Http\Controllers;

use CraftCms\Cms\Http\Responses\CpScreenResponse;
use JustinHoltWeb\Awesemo\Http\Controllers\Concerns\RendersScreens;
use JustinHoltWeb\Awesemo\Models\HealthIssue;
use JustinHoltWeb\Awesemo\Plugin;

use function CraftCms\Cms\t;

/**
 * Everything that can make icons render as blank squares, each with what to do about it.
 */
class HealthController
{
    use RendersScreens;

    public function __invoke(): CpScreenResponse
    {
        $plugin = Plugin::getInstance();
        $issues = $plugin->health->check();

        return new CpScreenResponse()
            ->title(t('Health', category: 'awesemo'))
            ->selectedSubnavItem('health')
            ->contentTemplate('awesemo/health/_index', [
                'issues' => $issues,
                'problems' => array_values(array_filter($issues, static fn (HealthIssue $issue) => $issue->getIsProblem())),
                'source' => $plugin->sources->getSource(),
                'info' => $plugin->catalog->info(),
                'cssUrls' => $this->screenCss(),
            ]);
    }
}
