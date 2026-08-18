<?php

namespace justinholtweb\awesemo\console\controllers;

use craft\console\Controller;
use craft\helpers\Console;
use justinholtweb\awesemo\Plugin;
use yii\console\ExitCode;

/**
 * `php craft awesemo/icons/…`
 *
 * The two jobs that need to run when *content* changes rather than when configuration does.
 */
class IconsController extends Controller
{
    /** Find every icon this site references, in templates and in content. */
    public function actionUsage(): int
    {
        $result = Plugin::getInstance()->usage->scan();

        $this->stdout(sprintf(
            "%d icons across %d templates and %d content rows.\n",
            count($result['icons']),
            $result['templates'],
            $result['elements'],
        ), Console::FG_GREEN);

        if ($result['unknown']) {
            $this->stdout("\nNames that do not resolve to anything:\n", Console::FG_YELLOW);

            foreach ($result['unknown'] as $name) {
                $this->stdout('  ' . $name . "\n");
            }
        }

        return ExitCode::OK;
    }

    /** Build the subset sprite from the last usage scan. */
    public function actionSprite(): int
    {
        $result = Plugin::getInstance()->svg->buildSprite();

        if ($result['icons'] === 0) {
            $this->stderr("Nothing to put in a sprite — run awesemo/icons/usage first.\n", Console::FG_RED);

            return ExitCode::UNAVAILABLE;
        }

        $this->stdout(sprintf("Sprite: %d icons, %d bytes → %s\n", $result['icons'], $result['bytes'], $result['path']), Console::FG_GREEN);

        if ($result['missing']) {
            $this->stdout('No path data for: ' . implode(', ', array_slice($result['missing'], 0, 20)) . "\n", Console::FG_YELLOW);
        }

        return ExitCode::OK;
    }
}
