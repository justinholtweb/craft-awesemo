<?php

namespace justinholtweb\awesemo\console\controllers;

use craft\console\Controller;
use craft\helpers\Console;
use justinholtweb\awesemo\models\HealthIssue;
use justinholtweb\awesemo\Plugin;
use yii\console\ExitCode;

/**
 * `php craft awesemo/health/check`
 *
 * Exits non-zero on an error, so a deploy that would have shipped a page of blank squares fails
 * where somebody is looking.
 */
class HealthController extends Controller
{
    /** Treat warnings as failures too. */
    public bool $strict = false;

    public function options($actionID): array
    {
        return array_merge(parent::options($actionID), ['strict']);
    }

    public function actionCheck(): int
    {
        $issues = Plugin::getInstance()->health->check();
        $worst = ExitCode::OK;

        foreach ($issues as $issue) {
            $colour = match ($issue->level) {
                HealthIssue::ERROR => Console::FG_RED,
                HealthIssue::WARNING => Console::FG_YELLOW,
                HealthIssue::OK => Console::FG_GREEN,
                default => Console::FG_GREY,
            };

            $this->stdout(str_pad(strtoupper($issue->level), 8), $colour);
            $this->stdout($issue->title . "\n");

            if ($issue->detail !== '') {
                $this->stdout('        ' . $issue->detail . "\n", Console::FG_GREY);
            }

            if ($issue->fix !== '') {
                $this->stdout('        → ' . $issue->fix . "\n", Console::FG_GREY);
            }

            if ($issue->items) {
                $this->stdout('        ' . implode(', ', array_slice($issue->items, 0, 15)) . "\n", Console::FG_GREY);
            }

            if ($issue->level === HealthIssue::ERROR || ($this->strict && $issue->level === HealthIssue::WARNING)) {
                $worst = ExitCode::UNAVAILABLE;
            }
        }

        return $worst;
    }
}
