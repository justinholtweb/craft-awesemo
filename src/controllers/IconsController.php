<?php

namespace justinholtweb\awesemo\controllers;

use Craft;
use craft\web\Controller;
use justinholtweb\awesemo\models\Icon;
use justinholtweb\awesemo\Plugin;
use yii\web\Response;

/**
 * The icon browser, and the JSON behind every picker in the plugin.
 *
 * One list endpoint serves the CP browser, the field input, the CKEditor plugin and the Redactor
 * plugin, so what an author sees is the same in all four places by construction rather than by
 * four implementations agreeing.
 */
class IconsController extends Controller
{
    /**
     * Every action here is control-panel only. The list, versions and render endpoints are read-only,
     * but a front-end account has no business calling them — and `versions?refresh=1` is an outbound
     * request per call.
     */
    public function beforeAction($action): bool
    {
        if (!parent::beforeAction($action)) {
            return false;
        }

        $this->requireCpRequest();

        return true;
    }

    public function actionIndex(): Response
    {
        $plugin = Plugin::getInstance();

        return $this->renderTemplate('awesemo/icons/_index', [
            'info' => $plugin->catalog->info(),
            'source' => $plugin->sources->getSource(),
            'styles' => $plugin->catalog->styles(),
            'categories' => $plugin->catalog->categories(),
            'canManage' => Craft::$app->getUser()->checkPermission(Plugin::PERMISSION_MANAGE),
        ]);
    }

    /** GET — search results for the browser and every picker. */
    public function actionList(): Response
    {
        $this->requireAcceptsJson();

        $request = Craft::$app->getRequest();
        $query = (string)$request->getParam('search', '');
        $limit = min(500, max(1, (int)$request->getParam('limit', 120)));
        $offset = max(0, (int)$request->getParam('offset', 0));

        $filters = array_filter([
            'style' => $request->getParam('style') ?: null,
            'category' => $request->getParam('category') ?: null,
        ]);

        $plugin = Plugin::getInstance();

        // A new container on an ephemeral host, or a site that never built one: build it now
        // rather than send the author off to find someone who can.
        $plugin->catalog->ensureBuilt();

        $results = $plugin->icons->search($query, $filters, $limit, $offset);
        $icons = [];

        foreach ($results['icons'] as $definition) {
            $style = $definition->preferredStyle($filters['style'] ?? $plugin->getSettings()->defaultStyle);
            $icon = new Icon(name: $definition->name, style: $style, family: $definition->custom ? 'custom' : 'classic');

            $icons[] = $definition->forJson() + [
                'key' => $icon->getKey(),
                'classes' => implode(' ', $icon->getClasses()),
                // The picker draws with the site's own font, but a custom upload has no glyph —
                // so it ships its markup and the picker inlines it.
                'svg' => $definition->custom ? (string)$icon->render(['mode' => 'svg']) : null,
            ];
        }

        return $this->asJson([
            'icons' => $icons,
            'total' => $results['total'],
            'built' => $plugin->catalog->getIsBuilt(),
            'styles' => $plugin->catalog->styles(),
        ]);
    }

    /** POST — download the icon list for the current source and write the catalogue. */
    public function actionBuild(): Response
    {
        $this->requirePostRequest();
        $this->requirePermission(Plugin::PERMISSION_MANAGE);

        $force = (bool)Craft::$app->getRequest()->getBodyParam('force', true);

        try {
            $result = Plugin::getInstance()->catalog->build(null, $force);
        } catch (\Throwable $e) {
            Craft::error('Catalogue build failed: ' . $e->getMessage(), Plugin::LOG_CATEGORY);

            if ($this->request->getAcceptsJson()) {
                return $this->asFailure($e->getMessage());
            }

            return $this->asFailure(Craft::t('awesemo', 'Could not build the catalogue: {message}', ['message' => $e->getMessage()]));
        }

        $message = Craft::t('awesemo', '{count} icons catalogued from Font Awesome {version}.', [
            'count' => $result['icons'],
            'version' => $result['version'],
        ]);

        return $this->asSuccess($message, $result);
    }

    /** POST — throw the catalogue away, for when a source is misconfigured and should not linger. */
    public function actionClear(): Response
    {
        $this->requirePostRequest();
        $this->requirePermission(Plugin::PERMISSION_MANAGE);

        Plugin::getInstance()->catalog->clear();

        return $this->asSuccess(Craft::t('awesemo', 'Catalogue cleared.'));
    }

    /** GET — every published version, so settings can offer a list instead of a text field. */
    public function actionVersions(): Response
    {
        $this->requireAcceptsJson();

        // Refreshing skips the cache and asks jsDelivr again, so only someone who manages the
        // catalogue gets to do it.
        $refresh = (bool)$this->request->getParam('refresh')
            && Craft::$app->getUser()->checkPermission(Plugin::PERMISSION_MANAGE);

        return $this->asJson([
            'versions' => Plugin::getInstance()->sources->availableVersions($refresh),
        ]);
    }

    /**
     * POST — render one icon exactly as the front end would.
     *
     * The CP is web-font-only for its own reasons, so a site in SVG mode cannot preview its real
     * output client-side; this is how the browser shows the snippet an author will actually get.
     */
    public function actionRender(): Response
    {
        $this->requireAcceptsJson();

        $request = Craft::$app->getRequest();
        $icon = Plugin::getInstance()->icons->resolve((string)$request->getParam('icon', ''), false);

        if ($icon === null) {
            return $this->asJson(['html' => '', 'found' => false]);
        }

        $options = $request->getParam('options');
        $options = is_array($options) ? $options : [];

        return $this->asJson([
            'found' => true,
            'key' => $icon->getKey(),
            'classes' => implode(' ', $icon->getClasses()),
            'html' => Plugin::getInstance()->renderer->html($icon, $options),
            'twig' => "{{ awesemo('" . $icon->getKey() . "') }}",
        ]);
    }
}
