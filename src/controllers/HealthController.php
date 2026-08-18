<?php

namespace justinholtweb\awesemo\controllers;

use craft\web\Controller;
use justinholtweb\awesemo\models\HealthIssue;
use justinholtweb\awesemo\Plugin;
use yii\web\Response;

/**
 * The screen that answers "why are the icons broken" before anyone has to ask.
 */
class HealthController extends Controller
{
    public function actionIndex(): Response
    {
        $this->requireCpRequest();

        $issues = Plugin::getInstance()->health->check();

        return $this->renderTemplate('awesemo/health/_index', [
            'issues' => $issues,
            'problems' => array_values(array_filter($issues, static fn(HealthIssue $issue) => $issue->getIsProblem())),
            'source' => Plugin::getInstance()->sources->getSource(),
            'info' => Plugin::getInstance()->catalog->info(),
        ]);
    }
}
