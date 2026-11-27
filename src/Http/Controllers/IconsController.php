<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Http\Controllers;

use CraftCms\Cms\Http\RespondsWithFlash;
use CraftCms\Cms\Http\Responses\CpScreenResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use JustinHoltWeb\Awesemo\Http\Controllers\Concerns\RendersScreens;
use JustinHoltWeb\Awesemo\Jobs\BuildCatalog;
use JustinHoltWeb\Awesemo\Models\Icon;
use JustinHoltWeb\Awesemo\Models\IconDefinition;
use JustinHoltWeb\Awesemo\Models\RenderOptions;
use JustinHoltWeb\Awesemo\Plugin;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

use function CraftCms\Cms\cp_url;
use function CraftCms\Cms\t;

/**
 * The icon browser, and the JSON behind every picker in the plugin.
 *
 * One list endpoint serves the CP browser, the field input and the CKEditor plugin, so what an
 * author sees is the same in every place by construction rather than by several implementations
 * agreeing.
 */
class IconsController
{
    use RendersScreens;
    use RespondsWithFlash;

    /** The most the list endpoint returns in one page. */
    public const int MAX_PAGE = 500;

    public function index(): CpScreenResponse
    {
        $plugin = Plugin::getInstance();
        $info = $plugin->catalog->info();

        return new CpScreenResponse()
            ->title(t('Icons', category: 'awesemo'))
            ->selectedSubnavItem('icons')
            ->contentTemplate('awesemo/icons/_index', [
                'info' => $info,
                'source' => $plugin->sources->getSource(),
                'styles' => $plugin->catalog->styles(),
                'categories' => $plugin->catalog->categories(),
                'canManage' => $this->canManage(),
                'cssUrls' => $this->screenCss(),
            ]);
    }

    /** GET — search results for the browser and every picker. */
    public function list(Request $request): JsonResponse
    {
        $plugin = Plugin::getInstance();
        $query = mb_substr((string) $request->query('search', ''), 0, 200);
        $limit = min(self::MAX_PAGE, max(1, (int) $request->query('limit', '120')));
        $offset = max(0, (int) $request->query('offset', '0'));
        $style = trim((string) $request->query('style', ''));
        $category = trim((string) $request->query('category', ''));
        $filters = array_filter(['style' => $style, 'category' => $category], static fn ($v) => $v !== '');

        // A new container on an ephemeral host, or a site that never built one: build it now
        // rather than send the author off to find someone who can.
        $plugin->catalog->ensureBuilt();

        $results = $plugin->icons->search($query, $filters, $limit, $offset);
        $default = $plugin->getSettings()->defaultStyle;
        $icons = [];

        foreach ($results['icons'] as $definition) {
            /** @var IconDefinition $definition */
            $icons[] = self::iconJson($definition, $filters['style'] ?? $default);
        }

        $styles = $plugin->catalog->styles();

        if ($plugin->getSettings()->allowCustomIcons && $plugin->customIcons->all() !== []) {
            $styles[] = 'custom';
        }

        return response()->json([
            'icons' => $icons,
            'total' => (int) $results['total'],
            'built' => $plugin->catalog->getIsBuilt(),
            'styles' => array_values($styles),
            'categories' => array_values($plugin->catalog->categories()),
        ]);
    }

    /**
     * GET — one icon rendered exactly as the front end would.
     *
     * The CP draws with the web font, so a site in SVG mode can't preview its real output
     * client-side; this is how a picker shows the markup an author will actually get. Options are
     * the presentational ones only, as for a stored value.
     */
    public function render(Request $request): JsonResponse
    {
        $plugin = Plugin::getInstance();
        $requested = mb_substr(trim((string) $request->query('icon', '')), 0, 200);
        $icon = $requested === '' ? null : $plugin->icons->resolve($requested, false);

        if ($icon === null) {
            return response()->json(['found' => false, 'key' => null, 'classes' => null, 'svg' => null, 'html' => '', 'label' => null]);
        }

        $options = $request->query('options');
        $options = RenderOptions::sanitizeStored(is_array($options) ? $options : []);
        $svg = null;

        try {
            if ($plugin->svg->symbolFor($icon) !== null) {
                $svg = (string) $plugin->renderer->html($icon, ['mode' => 'svg'] + $options);
            }
        } catch (Throwable) {
            $svg = null;
        }

        return response()->json([
            'found' => true,
            'key' => $icon->getKey(),
            'classes' => implode(' ', $icon->getClasses()),
            'svg' => $svg,
            'html' => (string) $plugin->renderer->html($icon, $options),
            'label' => $icon->getLabel(),
            'twig' => "{{ awesemo('".$icon->getKey()."') }}",
        ]);
    }

    /** GET — every published version, so settings can offer a list. Refreshing needs manage. */
    public function versions(Request $request): JsonResponse
    {
        // Refreshing skips the cache and asks jsDelivr again, so only someone who manages the
        // catalogue gets to do it.
        $refresh = $request->boolean('refresh') && $this->canManage();

        return response()->json([
            'versions' => Plugin::getInstance()->sources->availableVersions($refresh),
        ]);
    }

    /**
     * POST — rebuild the catalogue. Queued, because it is a download and a parse; the picker
     * still builds one synchronously the first time anyone needs it, so nothing waits on this.
     * `now=1` builds in the request instead, for a site with no queue runner.
     */
    public function build(Request $request): Response
    {
        $force = $request->boolean('force', true);

        if ($request->boolean('now')) {
            try {
                $result = Plugin::getInstance()->catalog->build(null, $force);
            } catch (Throwable $e) {
                Log::error(Plugin::LOG_PREFIX.'Catalogue build failed: '.$e->getMessage());

                return $this->asFailure(t('Could not build the catalogue: {message}', ['message' => $e->getMessage()], category: 'awesemo'));
            }

            return $this->asSuccess(t('{count} icons catalogued from Font Awesome {version}.', [
                'count' => $result['icons'] ?? 0,
                'version' => $result['version'] ?? '',
            ], category: 'awesemo'), $result, cp_url('awesemo/icons'));
        }

        BuildCatalog::dispatch($force);

        return $this->asSuccess(
            t('The catalogue is being rebuilt in the background. It is usually ready in a few seconds.', category: 'awesemo'),
            ['queued' => true],
            cp_url('awesemo/icons'),
        );
    }

    /** POST — throw the catalogue away, for when a source is misconfigured and should not linger. */
    public function clear(): Response
    {
        Plugin::getInstance()->catalog->clear();

        return $this->asSuccess(t('Catalogue cleared.', category: 'awesemo'), redirect: cp_url('awesemo/icons'));
    }

    /**
     * One search result as the picker draws it.
     *
     * @return array<string, mixed>
     */
    public static function iconJson(IconDefinition $definition, string $preferredStyle): array
    {
        $custom = $definition->custom;
        $style = $custom ? 'custom' : $definition->preferredStyle($preferredStyle);
        $icon = new Icon(name: $definition->name, style: $style, family: $custom ? 'custom' : ($style === 'brands' ? 'brands' : 'classic'));

        return $definition->forJson() + [
            'key' => $icon->getKey(),
            'classes' => implode(' ', $icon->getClasses()),
            'styles' => $custom ? ['custom'] : array_values($definition->styles),
            'custom' => $custom,
            // The picker draws with the site's own font, but a custom upload has no glyph — so it
            // ships its markup and the picker inlines it.
            'svg' => $custom ? (string) $icon->render(['mode' => 'svg']) : null,
        ];
    }
}
