<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo;

use CraftCms\Cms\Cp\Data\NavItem;
use CraftCms\Cms\Cp\Icons as CpIcons;
use CraftCms\Cms\Cp\IconSets;
use CraftCms\Cms\Gql\Events\GqlSchemaComponentsResolving;
use CraftCms\Cms\Mcp\CapabilityRegistry;
use CraftCms\Cms\Mcp\Events\CollectingServerInstructions;
use CraftCms\Cms\Plugin\Plugin as BasePlugin;
use CraftCms\Cms\Support\Html;
use CraftCms\Cms\Twig\Events\TwigCreated;
use CraftCms\Cms\Twig\Variables\CraftVariable;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\Ui\UiContext;
use CraftCms\Cms\Ui\UiControlTypes;
use CraftCms\Cms\User\Data\Permission;
use CraftCms\Cms\View\Events\TemplateGlobalsResolving;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use JustinHoltWeb\Awesemo\Console\Commands\CatalogBuildCommand;
use JustinHoltWeb\Awesemo\Console\Commands\CatalogClearCommand;
use JustinHoltWeb\Awesemo\Console\Commands\CatalogInfoCommand;
use JustinHoltWeb\Awesemo\Console\Commands\CatalogSearchCommand;
use JustinHoltWeb\Awesemo\Console\Commands\HealthCheckCommand;
use JustinHoltWeb\Awesemo\Console\Commands\IconsSpriteCommand;
use JustinHoltWeb\Awesemo\Console\Commands\IconsUsageCommand;
use JustinHoltWeb\Awesemo\Fields\IconField;
use JustinHoltWeb\Awesemo\Fields\IconsField;
use JustinHoltWeb\Awesemo\Gql\Queries\AwesemoQueries;
use JustinHoltWeb\Awesemo\Http\Middleware\DeliverFontAwesome;
use JustinHoltWeb\Awesemo\Mcp\AwesemoTools;
use JustinHoltWeb\Awesemo\Models\Settings;
use JustinHoltWeb\Awesemo\RichText\CkeditorIntegration;
use JustinHoltWeb\Awesemo\Services\Artifacts;
use JustinHoltWeb\Awesemo\Services\Catalog;
use JustinHoltWeb\Awesemo\Services\CustomIcons;
use JustinHoltWeb\Awesemo\Services\Delivery;
use JustinHoltWeb\Awesemo\Services\Fetcher;
use JustinHoltWeb\Awesemo\Services\Health;
use JustinHoltWeb\Awesemo\Services\Icons;
use JustinHoltWeb\Awesemo\Services\Renderer;
use JustinHoltWeb\Awesemo\Services\Sources;
use JustinHoltWeb\Awesemo\Services\Svg;
use JustinHoltWeb\Awesemo\Services\Usage;
use JustinHoltWeb\Awesemo\Twig\AwesemoVariable;
use JustinHoltWeb\Awesemo\Twig\Extension;
use JustinHoltWeb\Awesemo\Ui\Controls\IconPickerControl;
use JustinHoltWeb\Awesemo\Ui\SettingsForm;
use JustinHoltWeb\Awesemo\View\BladeDirectives;
use Override;
use Throwable;

use function CraftCms\Cms\currentUser;
use function CraftCms\Cms\t;

/**
 * Awesemo — Font Awesome, managed.
 *
 * Font Awesome in a CMS goes wrong in four places, and this plugin exists for all four: nobody
 * agrees which version is installed, authors have to type class names they cannot remember, two
 * copies end up on the page and fight, and the markup is stuck as a web font even when inline
 * SVG would be faster and cleaner.
 *
 * Services are container singletons. `Plugin::getInstance()->catalog` and friends are kept as
 * read-only property hooks, so code written against Awesemo 5 reads the same.
 *
 * @method Settings getSettings()
 */
class Plugin extends BasePlugin
{
    public const string PERMISSION_MANAGE = 'awesemo:manageIcons';

    /** Prefix for everything Awesemo logs, so it can be grepped out of the Laravel log. */
    public const string LOG_PREFIX = '[awesemo] ';

    /** Unchanged from 5.x: the tables are the same. */
    public string $schemaVersion = '1.1.0';

    /**
     * Sites upgrade from the last Awesemo 5 release, so `database/migrations/Install.php` can
     * describe the final schema and the upgrade migration only has to rename classes.
     */
    public string $minVersionRequired = '5.2.0';

    public bool $hasCpSection = true;

    public bool $hasCpSettings = true;

    protected array $fieldTypes = [
        IconField::class,
        IconsField::class,
    ];

    protected array $commands = [
        CatalogBuildCommand::class,
        CatalogInfoCommand::class,
        CatalogSearchCommand::class,
        CatalogClearCommand::class,
        IconsUsageCommand::class,
        IconsSpriteCommand::class,
        HealthCheckCommand::class,
    ];

    protected array $gqlQueries = [
        AwesemoQueries::class,
    ];

    /** The picker, the field input and the icon browser, on every CP page (not the front end). */
    protected array $scripts = [
        __DIR__.'/../resources/js/awesemo-cp.js' => 'js/awesemo-cp.js',
        __DIR__.'/../resources/js/awesemo-screens.js' => 'js/awesemo-screens.js',
    ];

    protected array $styles = [
        __DIR__.'/../resources/css/awesemo-cp.css' => 'css/awesemo-cp.css',
        __DIR__.'/../resources/css/awesemo-screens.css' => 'css/awesemo-screens.css',
    ];

    /**
     * ES modules loaded by URL rather than on every page: the picker's Vue component and the
     * CKEditor plugin. Front-end CSS for SVG mode lives here too.
     */
    protected array $publishables = [
        __DIR__.'/../resources/modules' => 'modules',
        __DIR__.'/../resources/css/awesemo.css' => 'css/awesemo.css',
    ];

    /** @var list<class-string> */
    private const array SERVICES = [
        Artifacts::class, Sources::class, Catalog::class, Icons::class, Renderer::class, Svg::class,
        Delivery::class, Fetcher::class, CustomIcons::class, Usage::class, Health::class, AwesemoVariable::class,
    ];

    public Artifacts $artifacts { get => app(Artifacts::class); }

    public Sources $sources { get => app(Sources::class); }

    public Catalog $catalog { get => app(Catalog::class); }

    public Icons $icons { get => app(Icons::class); }

    public Renderer $renderer { get => app(Renderer::class); }

    public Svg $svg { get => app(Svg::class); }

    public Delivery $delivery { get => app(Delivery::class); }

    public Fetcher $fetcher { get => app(Fetcher::class); }

    public CustomIcons $customIcons { get => app(CustomIcons::class); }

    public Usage $usage { get => app(Usage::class); }

    public Health $health { get => app(Health::class); }

    #[Override]
    protected static function createSettings(): Settings
    {
        return new Settings;
    }

    #[Override]
    public function register(): void
    {
        parent::register();

        // One of each per request: the resolver's memo, the catalogue's decoded JSON and the
        // sprite's subset are all per-request caches that only work if everybody shares them.
        foreach (self::SERVICES as $service) {
            $this->app->singleton($service);
        }
    }

    public function boot(CapabilityRegistry $capabilities, UiControlTypes $controlTypes, Router $router): void
    {
        $this->app->bind(Settings::class, fn () => $this->getSettings());

        $controlTypes->register(IconPickerControl::class);

        $this->bootTemplates();
        $this->bootDelivery($router);
        $this->bootGraphQl();
        $this->bootMcp($capabilities);

        // Editing affordances only: CKEditor inserts plain `<i class="fa-solid fa-user">`
        // markup, so content written through it survives this plugin being removed.
        app(CkeditorIntegration::class)->boot();
    }

    /**
     * `awesemo()` and `|awesemoIcons` in Twig; `awesemo.…` / `craft.awesemo.…` as a variable in
     * Twig and `$awesemo->…` in Blade; `@awesemo(…)` and `<x-awesemo-icon>` in Blade.
     */
    private function bootTemplates(): void
    {
        Event::listen(TwigCreated::class, function (TwigCreated $event): void {
            $event->twig->addExtension(new Extension);
        });

        Event::listen(TemplateGlobalsResolving::class, function (TemplateGlobalsResolving $event): void {
            $event->globals['awesemo'] = app(AwesemoVariable::class);
        });

        CraftVariable::macro('awesemo', fn () => app(AwesemoVariable::class));

        $this->callAfterResolving('blade.compiler', fn () => BladeDirectives::register());
    }

    /**
     * Put the stylesheet on the site's pages, and take everybody else's off them. Site requests
     * only — the CP gets its own copy through the scripts above.
     */
    private function bootDelivery(Router $router): void
    {
        $router->pushMiddlewareToGroup('craft.web', DeliverFontAwesome::class);
    }

    /**
     * Catalogue queries behind the `awesemoIcons:read` scope. The field values themselves need
     * no scope: an icon is readable wherever its entry is.
     */
    private function bootGraphQl(): void
    {
        Event::listen(GqlSchemaComponentsResolving::class, function (GqlSchemaComponentsResolving $event): void {
            $event->queries[t('Awesemo', category: 'awesemo')] = [
                AwesemoQueries::SCOPE.':read' => [
                    'label' => t('Look up and search icons, and read how Font Awesome is delivered (awesemoIcon, awesemoIcons, awesemoDelivery)', category: 'awesemo'),
                ],
            ];
        });
    }

    /**
     * Awesemo's tools on Craft's MCP server (`php artisan craft:mcp:serve`, or HTTP), and a line
     * in the instructions every client gets on connect. Icon fields describe themselves to core's
     * `elements_*` tools through their own interfaces.
     */
    private function bootMcp(CapabilityRegistry $capabilities): void
    {
        $capabilities->register(AwesemoTools::class);

        Event::listen(CollectingServerInstructions::class, function (CollectingServerInstructions $event): void {
            $event->instructions[] = 'Font Awesome icons (Awesemo): find one with awesemo_icons_search, then call awesemo_icon_get. Set an Icon or Icons field to its fieldValue ({name, style, family}; Icons takes a list). In rich text, insert its richText markup, which is what the editor’s icon button inserts.';
        });
    }

    /**
     * Laravel's scheduler (`php artisan schedule:run` from cron): rebuild a stale catalogue once a
     * week, so patch releases of the version range in settings arrive without anyone asking.
     */
    #[Override]
    protected function schedule(Schedule $schedule): void
    {
        $schedule->command(CatalogBuildCommand::class, ['--if-stale'])
            ->weekly()
            ->withoutOverlapping(30)
            ->when(fn () => $this->getSettings()->scheduleCatalogRefresh)
            ->name('awesemo:catalog:build --if-stale');
    }

    #[Override]
    protected function getPermissions(): array
    {
        return [
            new Permission(
                key: self::PERMISSION_MANAGE,
                label: t('Manage the catalogue and custom icons', category: 'awesemo'),
            ),
        ];
    }

    #[Override]
    public function getCpNavItem(): NavItem|array|null
    {
        $item = parent::getCpNavItem();

        if (! $item instanceof NavItem) {
            return $item;
        }

        $user = currentUser();
        $subnav = [
            new NavItem()->label(t('Icons', category: 'awesemo'))->href('awesemo/icons'),
        ];

        if ($this->getSettings()->allowCustomIcons) {
            $subnav[] = new NavItem()->label(t('Custom icons', category: 'awesemo'))->href('awesemo/custom');
        }

        $subnav[] = new NavItem()->label(t('Usage', category: 'awesemo'))->href('awesemo/usage');
        $subnav[] = new NavItem()->label(t('Health', category: 'awesemo'))->href('awesemo/health');

        if ($user?->isAdmin()) {
            $subnav[] = new NavItem()->label(t('Settings', category: 'awesemo'))->href('settings/plugins/awesemo');
        }

        $item->label(t('Awesemo', category: 'awesemo'))->subnav($subnav);

        return $this->customiseNavItem($item, $this->getSettings());
    }

    /**
     * The sidebar label and icon from settings: label, then pasted SVG (sanitised every time it's
     * drawn), then an icon name. Craft's own Settings → Control Panel Navigation overrides win,
     * because Craft applies them afterwards. A bad value never takes the nav down.
     */
    public function customiseNavItem(NavItem $item, Settings $settings): NavItem
    {
        $label = trim((string) $settings->navLabel);

        if ($label !== '') {
            $item->label($label);
        }

        $svg = trim((string) $settings->navIconSvg);
        $icon = trim((string) $settings->navIcon);

        try {
            if ($svg !== '' && Settings::isSvgMarkup($svg)) {
                $sanitised = Html::svg($svg, sanitize: true, namespace: true);

                if ($sanitised !== '') {
                    return $item->iconSvg($sanitised)->icon(null);
                }
            }

            if ($icon !== '' && IconSets::parse($icon) !== null) {
                // A custom set's icon (`set:name`) is drawn server-side.
                return $item->iconSvg(CpIcons::svg($icon))->icon(null);
            }

            if ($icon !== '' && Settings::cpIconExists($icon)) {
                return $item->icon($icon)->iconSvg(null);
            }
        } catch (Throwable $e) {
            Log::warning(self::LOG_PREFIX.'Couldn’t draw the custom nav icon: '.$e->getMessage());
        }

        return $item;
    }

    #[Override]
    public function settingsUi(UiContext $context = new UiContext): ?Ui
    {
        return SettingsForm::make($this->getSettings(), app(Sources::class), app(Catalog::class), $context);
    }
}
