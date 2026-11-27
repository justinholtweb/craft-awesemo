<?php

namespace justinholtweb\awesemo;

use Craft;
use craft\base\Model;
use craft\base\Plugin as BasePlugin;
use craft\events\RegisterComponentTypesEvent;
use craft\events\RegisterGqlQueriesEvent;
use craft\events\RegisterGqlSchemaComponentsEvent;
use craft\events\RegisterGqlTypesEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\events\RegisterUserPermissionsEvent;
use craft\helpers\Html;
use craft\services\Fields;
use craft\services\Gql;
use craft\services\UserPermissions;
use craft\web\Response;
use craft\web\twig\variables\CraftVariable;
use craft\web\UrlManager;
use craft\web\View;
use justinholtweb\awesemo\fields\IconField;
use justinholtweb\awesemo\fields\IconsField;
use justinholtweb\awesemo\gql\queries\AwesemoQueries;
use justinholtweb\awesemo\gql\types\DeliveryType;
use justinholtweb\awesemo\gql\types\IconInputType;
use justinholtweb\awesemo\gql\types\IconType;
use justinholtweb\awesemo\models\Icon;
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
use Throwable;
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

    /** The first Craft version whose MCP server Awesemo's tools are written for. */
    public const MCP_MIN_CRAFT_VERSION = '5.12.1';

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
        $this->registerGraphQl();
        $this->registerMcp();
    }

    /**
     * Whether this Craft has the MCP server Awesemo's tools need (5.12.1 or later).
     */
    public static function mcpAvailable(?string $craftVersion = null): bool
    {
        return version_compare($craftVersion ?? Craft::$app->getVersion(), self::MCP_MIN_CRAFT_VERSION, '>=')
            && class_exists(\craft\services\Mcp::class)
            && class_exists(\Mcp\Capability\Attribute\McpTool::class);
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

        return $this->customiseNavItem($item, $this->getSettings());
    }

    /**
     * The sidebar label and icon from settings: pasted SVG (sanitised every time it is drawn),
     * then an icon name, then Awesemo's own icon. Craft's own Settings → Control Panel Navigation
     * overrides still win, because Craft applies them afterwards. A bad value never breaks the nav.
     *
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    public function customiseNavItem(array $item, Settings $settings): array
    {
        $label = trim((string)$settings->navLabel);

        if ($label !== '') {
            $item['label'] = $label;
        }

        $svg = trim((string)$settings->navIconSvg);
        $icon = trim((string)$settings->navIcon);

        try {
            if ($svg !== '' && Settings::isSvgMarkup($svg)) {
                $sanitised = Html::svg($svg, true, true, true);

                if ($sanitised !== '') {
                    $item['icon'] = $sanitised;

                    return $item;
                }
            }

            if ($icon !== '' && Settings::cpIconExists($icon)) {
                $item['icon'] = $icon;
            }
        } catch (Throwable $e) {
            Craft::warning('Couldn’t draw the custom nav icon: ' . $e->getMessage(), self::LOG_CATEGORY);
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

    /**
     * Catalogue queries behind the `awesemoIcons:read` scope, and the field types' own types.
     * The field values themselves need no scope: an icon is readable wherever its entry is.
     */
    private function registerGraphQl(): void
    {
        Event::on(Gql::class, Gql::EVENT_REGISTER_GQL_TYPES, function(RegisterGqlTypesEvent $event) {
            $event->types[] = IconType::class;
            $event->types[] = IconInputType::class;
            $event->types[] = DeliveryType::class;
        });

        Event::on(Gql::class, Gql::EVENT_REGISTER_GQL_QUERIES, function(RegisterGqlQueriesEvent $event) {
            $event->queries = array_merge($event->queries, AwesemoQueries::getQueries());
        });

        Event::on(Gql::class, Gql::EVENT_REGISTER_GQL_SCHEMA_COMPONENTS, function(RegisterGqlSchemaComponentsEvent $event) {
            $event->queries[Craft::t('awesemo', 'Awesemo')] = [
                AwesemoQueries::SCOPE . ':read' => [
                    'label' => Craft::t('awesemo', 'Look up and search icons, and read how Font Awesome is delivered (awesemoIcon, awesemoIcons, awesemoDelivery)'),
                ],
            ];
        });
    }

    /**
     * MCP, on Craft 5.12.1 and later. Nothing here touches an MCP class on older Craft, where
     * the server does not exist.
     *
     * Three parts: Awesemo's own tools; Icon fields serialised for core's `elements_*` tools as
     * objects instead of the JSON string they are stored as (their input side comes from the
     * GraphQL mutation type, which core reads on its own); and a line in the instructions every
     * client gets on connect, so an agent writing rich text inserts the same markup an author's
     * picker would.
     */
    private function registerMcp(): void
    {
        if (!self::mcpAvailable()) {
            return;
        }

        Event::on(
            \craft\services\Mcp::class,
            \craft\services\Mcp::EVENT_REGISTER_CAPABILITY_TYPES,
            static function(RegisterComponentTypesEvent $event) {
                $event->types[] = mcp\AwesemoTools::class;
            },
        );

        Event::on(
            \craft\mcp\serializers\ElementSerializer::class,
            \craft\mcp\serializers\ElementSerializer::EVENT_SERIALIZING,
            static function(\craft\mcp\events\ElementSerializing $event) {
                $event->serializedData = self::serializeIconFields($event->element, $event->serializedData);
            },
        );

        Event::on(
            \craft\mcp\AdminInstructions::class,
            \craft\mcp\AdminInstructions::EVENT_COLLECT_SERVER_INSTRUCTIONS,
            static function(\craft\mcp\events\CollectingServerInstructions $event) {
                $event->instructions[] = 'Font Awesome icons (Awesemo): find one with awesemo_icons_search, then call awesemo_icon_get. Set an Icon or Icons field to its fieldValue ({name, style, family}; Icons takes a list). In rich text, insert its richText markup, which is what the editor’s icon button inserts.';
            },
        );
    }

    /**
     * Icon and Icons field values as objects — `{name, style, family, key, label, classes}` — in
     * place of the storage JSON string.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function serializeIconFields(\craft\base\ElementInterface $element, array $data): array
    {
        foreach ($element->getFieldLayout()?->getCustomFields() ?? [] as $field) {
            if (!$field instanceof IconField || !array_key_exists($field->handle, $data)) {
                continue;
            }

            try {
                $value = $element->getFieldValue($field->handle);

                $data[$field->handle] = match (true) {
                    $field instanceof IconsField => array_values(array_map(
                        static fn(Icon $icon) => $icon->jsonSerialize(),
                        is_array($value) ? $value : [],
                    )),
                    $value instanceof Icon => $value->jsonSerialize(),
                    default => null,
                };
            } catch (Throwable $e) {
                Craft::warning("Couldn’t serialise {$field->handle} for MCP: " . $e->getMessage(), self::LOG_CATEGORY);
            }
        }

        return $data;
    }
}
