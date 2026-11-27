<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Console\Commands;

use CraftCms\Cms\Console\CraftCommand;
use Illuminate\Console\Command;
use JustinHoltWeb\Awesemo\Models\HealthIssue;
use JustinHoltWeb\Awesemo\Plugin;
use Override;

/**
 * The health screen, for a deploy script.
 *
 * Exits non-zero on an error, so a deploy that would have shipped a page of blank squares fails
 * where somebody is looking.
 */
class HealthCheckCommand extends Command
{
    use CraftCommand;

    #[Override]
    protected $signature = 'awesemo:health:check {--strict : Treat warnings as failures too}';

    #[Override]
    protected $description = 'Runs Awesemo’s health checks; exits non-zero on an error.';

    #[Override]
    protected $aliases = ['awesemo/health/check'];

    public function handle(): int
    {
        $worst = self::SUCCESS;
        $strict = (bool) $this->option('strict');

        foreach (Plugin::getInstance()->health->check() as $issue) {
            $style = match ($issue->level) {
                HealthIssue::ERROR => 'error',
                HealthIssue::WARNING => 'comment',
                HealthIssue::OK => 'info',
                default => null,
            };

            $this->line(str_pad(strtoupper($issue->level), 8).$issue->title, $style);

            if ($issue->detail !== '') {
                $this->line('        '.$issue->detail);
            }

            if ($issue->fix !== '') {
                $this->line('        → '.$issue->fix);
            }

            if ($issue->items) {
                $this->line('        '.implode(', ', array_slice($issue->items, 0, 15)));
            }

            if ($issue->level === HealthIssue::ERROR || ($strict && $issue->level === HealthIssue::WARNING)) {
                $worst = self::FAILURE;
            }
        }

        return $worst;
    }
}
