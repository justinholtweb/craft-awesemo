<?php

namespace justinholtweb\awesemo\controllers;

use Craft;
use craft\helpers\UrlHelper;
use craft\web\Controller;
use craft\web\UploadedFile;
use justinholtweb\awesemo\models\CustomIcon;
use justinholtweb\awesemo\Plugin;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * The site's own SVGs: upload, name, use like any other icon.
 */
class CustomIconsController extends Controller
{
    public function beforeAction($action): bool
    {
        if (!parent::beforeAction($action)) {
            return false;
        }

        $this->requireCpRequest();
        $this->requirePermission(Plugin::PERMISSION_MANAGE);

        if (!Plugin::getInstance()->getSettings()->allowCustomIcons) {
            throw new NotFoundHttpException('Custom icons are switched off.');
        }

        return true;
    }

    public function actionIndex(): Response
    {
        return $this->renderTemplate('awesemo/custom/_index', [
            'icons' => Plugin::getInstance()->customIcons->all(),
        ]);
    }

    public function actionEdit(?int $iconId = null, ?CustomIcon $icon = null): Response
    {
        $icon ??= $iconId !== null
            ? Plugin::getInstance()->customIcons->findById($iconId)
            : new CustomIcon();

        if ($icon === null) {
            throw new NotFoundHttpException('No such icon.');
        }

        return $this->renderTemplate('awesemo/custom/_edit', [
            'icon' => $icon,
            'isNew' => $icon->id === null,
        ]);
    }

    public function actionSave(): Response
    {
        $this->requirePostRequest();

        $request = Craft::$app->getRequest();
        $iconId = $request->getBodyParam('iconId');
        $service = Plugin::getInstance()->customIcons;

        $icon = $iconId ? $service->findById((int)$iconId) : new CustomIcon();

        if ($icon === null) {
            throw new NotFoundHttpException('No such icon.');
        }

        $icon->setName($request->getBodyParam('name', $icon->name));
        $icon->label = (string)$request->getBodyParam('label', $icon->label);
        $icon->setKeywords($request->getBodyParam('keywords', $icon->keywords));

        // Either half of the form is enough: a file, or markup pasted into the textarea. Editing
        // a name without touching either keeps the artwork that is already there.
        $svg = (string)$request->getBodyParam('svg', '');
        $upload = UploadedFile::getInstanceByName('file');

        if ($upload !== null && $upload->tempName !== '') {
            $svg = (string)file_get_contents($upload->tempName);
        }

        if (trim($svg) !== '') {
            try {
                $parsed = $service->parseSvg($svg);
            } catch (\Throwable $e) {
                $icon->addError('body', $e->getMessage());

                return $this->failure($icon);
            }

            $icon->width = $parsed['width'];
            $icon->height = $parsed['height'];
            $icon->body = $parsed['body'];
        }

        if ($icon->name === '' && $upload !== null) {
            // A file called `acme-logo.svg` has already said what it wants to be called.
            $icon->setName(pathinfo($upload->name, PATHINFO_FILENAME));
        }

        if (!$service->save($icon)) {
            return $this->failure($icon);
        }

        return $this->asModelSuccess(
            $icon,
            Craft::t('awesemo', 'Icon saved.'),
            'icon',
            ['redirect' => UrlHelper::cpUrl('awesemo/custom')],
        );
    }

    public function actionDelete(): Response
    {
        $this->requirePostRequest();

        $id = (int)Craft::$app->getRequest()->getBodyParam('id');

        if (!Plugin::getInstance()->customIcons->delete($id)) {
            return $this->asFailure(Craft::t('awesemo', 'No such icon.'));
        }

        return $this->asSuccess(Craft::t('awesemo', 'Icon deleted.'), [], UrlHelper::cpUrl('awesemo/custom'));
    }

    private function failure(CustomIcon $icon): Response
    {
        return $this->asModelFailure(
            $icon,
            Craft::t('awesemo', 'Could not save that icon.'),
            'icon',
        );
    }
}
