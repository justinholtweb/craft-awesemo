<?php

namespace justinholtweb\awesemo\controllers;

use Craft;
use craft\web\Controller;
use justinholtweb\awesemo\Plugin;
use yii\web\Response;

/**
 * Where every icon on this site is written, and the sprite built from that answer.
 */
class UsageController extends Controller
{
    public function actionIndex(): Response
    {
        $this->requireCpRequest();

        $plugin = Plugin::getInstance();
        $usage = $plugin->usage->cached();
        $spriteFile = $plugin->svg->spriteFile();

        return $this->renderTemplate('awesemo/usage/_index', [
            'usage' => $usage,
            'canManage' => Craft::$app->getUser()->checkPermission(Plugin::PERMISSION_MANAGE),
            'sprite' => [
                'built' => $spriteFile !== null,
                'builtAt' => $spriteFile !== null ? filemtime($spriteFile) : null,
                'bytes' => $spriteFile !== null ? filesize($spriteFile) : 0,
                'url' => $plugin->svg->getSpriteUrl(),
            ],
            'mode' => $plugin->getSettings()->mode,
        ]);
    }

    /** POST — walk the templates and the content. Not cheap on a big site, so never automatic. */
    public function actionScan(): Response
    {
        $this->requirePostRequest();
        $this->requirePermission(Plugin::PERMISSION_MANAGE);

        $result = Plugin::getInstance()->usage->scan();

        return $this->asSuccess(
            Craft::t('awesemo', '{icons} icons found across {templates} templates and {elements} entries.', [
                'icons' => count($result['icons']),
                'templates' => $result['templates'],
                'elements' => $result['elements'],
            ]),
            ['scannedAt' => $result['scannedAt']],
        );
    }

    /** POST — build a sprite holding exactly what the scan found. */
    public function actionSprite(): Response
    {
        $this->requirePostRequest();
        $this->requirePermission(Plugin::PERMISSION_MANAGE);

        $result = Plugin::getInstance()->svg->buildSprite();

        if ($result['icons'] === 0) {
            return $this->asFailure(Craft::t('awesemo', 'Nothing to put in a sprite. Scan usage first, and check the catalogue has SVG path data.'));
        }

        return $this->asSuccess(
            Craft::t('awesemo', 'Sprite built: {icons} icons, {size}.', [
                'icons' => $result['icons'],
                'size' => Craft::$app->getFormatter()->asShortSize($result['bytes'], 1),
            ]),
            $result,
        );
    }
}
