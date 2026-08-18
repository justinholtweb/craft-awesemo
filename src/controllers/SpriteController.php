<?php

namespace justinholtweb\awesemo\controllers;

use Craft;
use craft\web\Controller;
use justinholtweb\awesemo\Plugin;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Serves the generated sprite.
 *
 * A public, anonymous, read-only route that returns one file from this plugin's own storage
 * directory and takes no parameters at all — the `?v=` on the URL exists for the browser cache
 * and is never read here.
 */
class SpriteController extends Controller
{
    public array|int|bool $allowAnonymous = true;

    public function actionIndex(): Response
    {
        $svg = Plugin::getInstance()->svg->readSprite();

        if ($svg === null) {
            throw new NotFoundHttpException('No sprite has been built.');
        }

        $response = Craft::$app->getResponse();
        $response->format = Response::FORMAT_RAW;
        $response->content = $svg;
        $response->getHeaders()
            ->set('content-type', 'image/svg+xml')
            // Immutable in practice: the URL carries the sprite's mtime, so a changed sprite is a
            // changed URL and a stale copy can never be served for the current one.
            ->set('cache-control', 'public, max-age=31536000, immutable');

        return $response;
    }
}
