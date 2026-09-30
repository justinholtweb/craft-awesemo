<?php

namespace justinholtweb\awesemo;

use Craft;
use craft\base\Model;
use craft\base\Plugin as BasePlugin;
use craft\events\RegisterComponentTypesEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\events\RegisterUserPermissionsEvent;
use craft\services\Fields;
use craft\services\UserPermissions;
use craft\web\Response;
use craft\web\twig\variables\CraftVariable;
use craft\web\UrlManager;
use craft\web\View;
use justinholtweb\awesemo\fields\IconField;
use justinholtweb\awesemo\fields\IconsField;
use justinholtweb\awesemo\models\Settings;
use justinholtweb\awesemo\services\Artifacts;
use justinholtweb\awesemo\services\Catalog;
use justinholtweb\awesemo\services\CustomIcons;
use justinholtweb\awesemo\services\Delivery;
use justinholtweb\awesemo\services\Fetcher;
use justinholtweb\awesemo\services\Health;
use justinholtweb\awesemo\services\Icons;
use justinholtweb\awesemo\services\Renderer;
use justinholtweb\awesemo\services\Sources;
use justinholtweb\awesemo\services\Svg;
use justinholtweb\awesemo\services\Usage;
use justinholtweb\awesemo\twig\AwesemoVariable;
use justinholtweb\awesemo\twig\Extension;
use yii\base\Event;

/**
 * Awesemo — Font Awesome, managed.
 *
 * Font Awesome in a CMS goes wrong in four places, and this plugin exists for all four: nobody
 * agrees which version is installed, authors have to type class names they cannot remember, two
 * copies end up on the page and fight, and the markup is stuck as a web font even when inline
 * SVG would be faster and cleaner.
 *
 * @property-read Artifacts $artifacts
 * @property-read Sources $sources
 * @property-read Catalog $catalog
 * @property-read Icons $icons
 * @property-read Renderer $renderer
 * @property-read Svg $svg
 * @property-read Delivery $delivery
 * @property-read Fetcher $fetcher
 * @property-read CustomIcons $customIcons
 * @property-read Usage $usage
 * @property-read Health $health
 * @property-read Settings $settings
 *
 * @method Settings getSettings()
 */
class Plugin extends BasePlugin
{
    public const PERMISSION_MANAGE = 'awesemo:manageIcons';

    /** Log category used by everything in the plugin. */
    public const LOG_CATEGORY = 'awesemo';

    public string $schemaVersion = '1.1.0';

    public bool $hasCpSection = true;

    public bool $hasCpSettings = true;

    public static function config(): array
    {
        return [
            'components' => [
                'artifacts' => Artifacts::class,
                'sources' => Sources::class,
                'catalog' => Catalog::class,
                'icons' => Icons::class,
                'renderer' => Renderer::class,
                'svg' => Svg::class,
                'delivery' => Delivery::class,
                'fetcher' => Fetcher::class,
                'customIcons' => CustomIcons::class,
                'usage' => Usage::class,
                'health' => Health::class,
            ],
        ];
    }

    public function init(): void
    {
        parent::init();

        $this->registerFieldTypes();
        $this->registerRoutes();
        $this->registerPermissions();
        $this->registerTwig();
        $this->registerDelivery();
        $this->registerRichTextIntegrations();
    }

    public function getCpNavItem(): ?array
    {
        $item = parent::getCpNavItem();
        $item['label'] = Craft::t('awesemo', 'Awesemo');

        $item['subnav'] = [
            'icons' => [
                'label' => Craft::t('awesemo', 'Icons'),
                'url' => 'awesemo/icons',
            ],
        ];

        if ($this->getSettings()->allowCustomIcons) {
            $item['subnav']['custom'] = [
                'label' => Craft::t('awesemo', 'Custom icons'),
                'url' => 'awesemo/custom',
            ];
        }

        $item['subnav']['usage'] = [
            'label' => Craft::t('awesemo', 'Usage'),
            'url' => 'awesemo/usage',
        ];

        $item['subnav']['health'] = [
            'label' => Craft::t('awesemo', 'Health'),
            'url' => 'awesemo/health',
        ];

        if (Craft::$app->getUser()->getIsAdmin()) {
            $item['subnav']['settings'] = [
                'label' => Craft::t('awesemo', 'Settings'),
                'url' => 'settings/plugins/awesemo',
            ];
        }

        return $item;
    }

    protected function createSettingsModel(): ?Model
    {
        return new Settings();
    }

    protected function settingsHtml(): ?string
    {
        $settings = $this->getSettings();

        return Craft::$app->getView()->renderTemplate('awesemo/settings', [
            'plugin' => $this,
            'settings' => $settings,
            'source' => $this->sources->forSettings($settings),
            'info' => $this->catalog->info(),
            'versions' => $this->sources->availableVersions(),
        ]);
    }

    private function registerFieldTypes(): void
    {
        Event::on(Fields::class, Fields::EVENT_REGISTER_FIELD_TYPES, function(RegisterComponentTypesEvent $event) {
            $event->types[] = IconField::class;
            $event->types[] = IconsField::class;
        });
    }

    private function registerRoutes(): void
    {
        Event::on(UrlManager::class, UrlManager::EVENT_REGISTER_CP_URL_RULES, function(RegisterUrlRulesEvent $event) {
            $event->rules += [
                'awesemo' => 'awesemo/icons/index',
                'awesemo/icons' => 'awesemo/icons/index',
                'awesemo/custom' => 'awesemo/custom-icons/index',
                'awesemo/custom/new' => 'awesemo/custom-icons/edit',
                'awesemo/custom/<iconId:\d+>' => 'awesemo/custom-icons/edit',
                'awesemo/usage' => 'awesemo/usage/index',
                'awesemo/health' => 'awesemo/health/index',
            ];
        });

        Event::on(UrlManager::class, UrlManager::EVENT_REGISTER_SITE_URL_RULES, function(RegisterUrlRulesEvent $event) {
            if (!$this->getSettings()->spriteRoute) {
                return;
            }

            // A fixed path, because a `<use href>` has to be stable across deploys — the query
            // string is what changes when the sprite does.
            $event->rules += [
                'awesemo/sprite.svg' => 'awesemo/sprite/index',
            ];
        });
    }

    private function registerPermissions(): void
    {
        Event::on(UserPermissions::class, UserPermissions::EVENT_REGISTER_PERMISSIONS, function(RegisterUserPermissionsEvent $event) {
            $event->permissions[] = [
                'heading' => Craft::t('awesemo', 'Awesemo'),
                'permissions' => [
                    self::PERMISSION_MANAGE => [
                        'label' => Craft::t('awesemo', 'Manage the catalogue and custom icons'),
                    ],
                ],
            ];
        });
    }

    private function registerTwig(): void
    {
        Event::on(CraftVariable::class, CraftVariable::EVENT_INIT, function(Event $event) {
            $event->sender->set('awesemo', AwesemoVariable::class);
        });

        Craft::$app->getView()->registerTwigExtension(new Extension());
    }

    /**
     * Put the stylesheet on the page, and take everybody else's off it.
     *
     * Registration hangs off the page-template render rather than off `init()`, because at plugin
     * init time there is no view worth registering against yet, and a CP request would get the
     * site's stylesheet for no reason.
     */
    private function registerDelivery(): void
    {
        $request = Craft::$app->getRequest();

        if ($request->getIsConsoleRequest() || $request->getIsCpRequest()) {
            return;
        }

        Event::on(View::class, View::EVENT_BEFORE_RENDER_PAGE_TEMPLATE, function() {
            if ($this->delivery->getShouldAutoRegister()) {
                $this->delivery->register();
            }
        });

        if (!$this->getSettings()->dedupe) {
            return;
        }

        // After `prepare()`, which is the point at which `content` holds the finished page
        // whatever format the response started life as.
        Event::on(Response::class, Response::EVENT_AFTER_PREPARE, function() {
            $response = Craft::$app->getResponse();

            if (!is_string($response->content) || $response->content === '') {
                return;
            }

            if (!str_contains(strtolower((string)$response->getHeaders()->get('content-type', 'text/html')), 'html')) {
                return;
            }

            if (!$this->sources->getSource()->getIsDelivering()) {
                return;
            }

            $response->content = $this->delivery->dedupe($response->content);
        });
    }

    /**
     * Editing affordances only.
     *
     * What the editors insert is plain `<i class="fa-solid fa-user">` markup — the same thing a
     * developer would type — so content written through them survives this plugin being removed,
     * moves between CKEditor and Redactor untouched, and needs nothing at render time.
     */
    private function registerRichTextIntegrations(): void
    {
        // Purification runs on save, which can be a console request — a resave, a migration, an
        // Element API write — so this one is not CP-only.
        (new richtext\PurifierSupport())->register();

        if (!Craft::$app->getRequest()->getIsCpRequest()) {
            return;
        }

        (new richtext\CkeditorIntegration())->register();
        (new richtext\RedactorIntegration())->register();
    }
}
