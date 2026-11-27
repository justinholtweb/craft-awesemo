<?php

declare(strict_types=1);

namespace JustinHoltWeb\Awesemo\Mcp;

use CraftCms\Cms\Mcp\Attributes\RequiresPermission;
use CraftCms\Cms\Mcp\McpActor;
use CraftCms\Cms\User\Contracts\CraftUser;
use JustinHoltWeb\Awesemo\Helpers\Names;
use JustinHoltWeb\Awesemo\Helpers\Presenter;
use JustinHoltWeb\Awesemo\Models\HealthIssue;
use JustinHoltWeb\Awesemo\Models\IconDefinition;
use JustinHoltWeb\Awesemo\Models\Settings;
use JustinHoltWeb\Awesemo\Plugin;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\ToolAnnotations;
use Throwable;

/**
 * Awesemo's tools for Craft's MCP server (registered in Plugin::bootMcp()).
 *
 * The split follows the control panel. Looking icons up is what the field picker does, so any
 * control panel user can do it. The Icons, Usage and Health screens need access to Awesemo.
 * Building the catalogue and scanning for usage need *Manage the catalogue*. Every tool re-checks
 * its permission against the MCP actor, on top of the discovery filter.
 *
 * Plugin services are container singletons, reached through Plugin::getInstance() so the code
 * reads the same as Awesemo 5.2.
 *
 * Tool names and output shapes are final — public approvals are stored by name — and shared with
 * Awesemo 5.2.
 */
class AwesemoTools
{
    private const STYLE_FILTER = ['solid', 'regular', 'light', 'thin', 'duotone', 'brands', 'custom', null];

    private const MODE_FILTER = [Settings::MODE_WEBFONT, Settings::MODE_SVG, Settings::MODE_SPRITE, null];

    private const SIZES = ['xs', 'sm', 'lg', 'xl', '2xl', '2x', '3x', '4x', '5x', '6x', '7x', '8x', '9x', '10x', null];

    private const ANIMATIONS = ['spin', 'spin-pulse', 'beat', 'fade', 'beat-fade', 'bounce', 'shake', 'flip', null];

    public function __construct(private McpActor $actor) {}

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'awesemo_status',
        description: 'Which Font Awesome this site is on and how icons render: the source (cdn, kit, local or none), the version asked for and the version actually installed, the render mode (webfont, svg or sprite), the stylesheets a page loads, and the state of the icon catalogue (how many icons, whether SVG path data and style data are available, when it was built).',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    #[RequiresPermission('accessCp')]
    #[RequiresPermission('accessPlugin-awesemo')]
    public function status(): array
    {
        $this->user('accessPlugin-awesemo');
        $plugin = Plugin::getInstance();
        $info = $plugin->catalog->info();

        return Presenter::delivery() + [
            'catalog' => [
                'built' => (bool) $info['built'],
                'version' => $info['version'] !== '' ? $info['version'] : null,
                'builtAt' => $info['builtAt'] !== null ? gmdate('c', (int) $info['builtAt']) : null,
                'icons' => (int) $info['icons'],
                'searchable' => (int) $info['searchable'],
                'aliases' => (int) $info['aliases'],
                'legacyNames' => (int) $info['shims'],
                'hasPathData' => (bool) $info['hasPaths'],
                'hasStyleData' => (bool) $info['hasStyleData'],
                'builtFrom' => $info['from'] !== '' ? $info['from'] : null,
            ],
            'customIcons' => $plugin->getSettings()->allowCustomIcons ? count($plugin->customIcons->all()) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'awesemo_icons_search',
        description: 'Searches every icon an author can pick: the installed Font Awesome version plus icons uploaded to this site. Ranked like the picker: exact name, then alias, prefix, substring, label, Font Awesome’s own search terms and categories. Each result’s key (e.g. solid:user) is the value to pass to awesemo_icon_get or to store in an Icon field. Leave query empty to browse, optionally by category (see awesemo_categories_list).',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    #[RequiresPermission('accessCp')]
    public function searchIcons(
        #[Schema(description: 'What to look for: a name, a word from the label, or a concept (“arrow”, “money”, “social”).')]
        string $query = '',
        #[Schema(enum: self::STYLE_FILTER, description: 'Only icons that come in this style. `custom` lists the site’s uploads only.')]
        ?string $style = null,
        #[Schema(description: 'Only icons in this category, as awesemo_categories_list names it.')]
        ?string $category = null,
        #[Schema(minimum: 1, maximum: 100)]
        int $limit = 24,
        #[Schema(minimum: 0)]
        int $offset = 0,
    ): array {
        $this->user();
        $plugin = Plugin::getInstance();
        $this->ensureCatalog();

        $limit = max(1, min(100, $limit));
        $offset = max(0, $offset);
        $filters = array_filter(['style' => $style, 'category' => $category], static fn ($v) => $v !== null && $v !== '');
        $results = $plugin->icons->search($query, $filters, $limit, $offset);
        $default = $plugin->getSettings()->defaultStyle;

        $icons = array_map(
            static fn (IconDefinition $definition) => Presenter::definition($definition, $style && $style !== 'custom' ? $style : $default),
            $results['icons'],
        );

        $next = $offset + count($icons);

        return [
            'total' => (int) $results['total'],
            'count' => count($icons),
            'nextOffset' => $next < $results['total'] ? $next : null,
            'icons' => array_values($icons),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'awesemo_icon_get',
        description: 'Resolves one icon the way a template would — any spelling: `user`, `solid:user`, `fa-solid fa-user`, `fab fa-github`, or a Font Awesome 4/5 name like `fa fa-thumbs-o-up`, which resolves to its modern equivalent — and returns everything needed to use it: fieldValue (to store in an Icon or Icons field through elements_update), richText (the exact <i> markup the CKEditor button inserts), twig, classes, code point, styles and the rendered html. When nothing matches, found is false and suggestions lists the closest names.',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    #[RequiresPermission('accessCp')]
    public function getIcon(
        #[Schema(minLength: 1, maxLength: 200, description: 'The icon, in any spelling a template accepts.')]
        string $icon,
        #[Schema(enum: self::MODE_FILTER, description: 'Render html in this mode. Defaults to the site’s render mode.')]
        ?string $mode = null,
        #[Schema(enum: self::SIZES)]
        ?string $size = null,
        ?bool $fixedWidth = null,
        #[Schema(enum: self::ANIMATIONS)]
        ?string $animation = null,
        #[Schema(maxLength: 200, description: 'An accessible name. Without one the rendered icon is aria-hidden.')]
        ?string $label = null,
    ): array {
        $this->user();
        $plugin = Plugin::getInstance();
        $this->ensureCatalog();

        $input = trim($icon);
        $parsed = Names::parse($input);
        $resolved = $plugin->icons->resolve($input, false);

        if ($resolved === null) {
            return [
                'requested' => $input,
                'found' => false,
                'suggestions' => $this->suggest($parsed['name']),
            ];
        }

        $options = array_filter([
            'mode' => $mode,
            'size' => $size,
            'fixedWidth' => $fixedWidth,
            'animation' => $animation,
            'label' => $label,
        ], static fn ($v) => $v !== null && $v !== '');

        return [
            'requested' => $input,
            'found' => true,
            'resolvedFrom' => $this->resolvedFrom($parsed['name'], $resolved->name, $resolved->getIsCustom()),
            'icon' => Presenter::icon($resolved),
            'html' => (string) $resolved->render($options),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'awesemo_categories_list',
        description: 'The categories and styles in the installed Font Awesome catalogue, for filtering awesemo_icons_search. Categories come from Font Awesome’s own categories.yml; a kit or self-hosted package without metadata has none.',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    #[RequiresPermission('accessCp')]
    public function listCategories(): array
    {
        $this->user();
        $plugin = Plugin::getInstance();
        $this->ensureCatalog();

        $styles = $plugin->catalog->styles();

        if ($plugin->getSettings()->allowCustomIcons && $plugin->customIcons->all() !== []) {
            $styles[] = 'custom';
        }

        return [
            'categories' => array_values($plugin->catalog->categories()),
            'styles' => array_values($styles),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'awesemo_health_check',
        description: 'Runs Awesemo’s health checks, as the Health screen does: unknown icon names in templates and content, a stale or missing catalogue, an unreachable source, a missing stylesheet subset, other copies of Font Awesome on the page, and SVG mode without path data. Each issue has a level (error, warning, note, ok), what is wrong (detail), how to fix it (fix) and the affected items. Passing checks are left out unless includePassing is true.',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    #[RequiresPermission('accessCp')]
    #[RequiresPermission('accessPlugin-awesemo')]
    public function healthCheck(
        #[Schema(description: 'Also list the checks that passed.')]
        bool $includePassing = false,
    ): array {
        $this->user('accessPlugin-awesemo');
        $issues = Plugin::getInstance()->health->check();

        $problems = count(array_filter($issues, static fn (HealthIssue $issue) => $issue->getIsProblem()));

        if (! $includePassing) {
            $issues = array_filter($issues, static fn (HealthIssue $issue) => $issue->level !== HealthIssue::OK);
        }

        return [
            'problems' => $problems,
            'issues' => array_values(array_map(static function (HealthIssue $issue): array {
                $data = $issue->toArray();
                unset($data['actionUrl'], $data['actionLabel']);

                return $data;
            }, $issues)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'awesemo_usage_get',
        description: 'Which icons the site uses and where, from the last usage scan of templates and element content: each icon’s key, how many times it appears, whether the catalogue knows it, and the templates and elements it appears in. Unknown names are the ones that render as nothing. scanned is false when no scan has run; awesemo_usage_scan runs one.',
        annotations: new ToolAnnotations(readOnlyHint: true),
    )]
    #[RequiresPermission('accessCp')]
    #[RequiresPermission('accessPlugin-awesemo')]
    public function getUsage(
        #[Schema(description: 'Only icons the catalogue does not know.')]
        bool $unknownOnly = false,
        #[Schema(minimum: 1, maximum: 200)]
        int $limit = 50,
        #[Schema(minimum: 0)]
        int $offset = 0,
    ): array {
        $this->user('accessPlugin-awesemo');

        return $this->usage(Plugin::getInstance()->usage->cached(), $unknownOnly, $limit, $offset);
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'awesemo_usage_scan',
        description: 'Scans every site template and element’s content for Font Awesome icons and saves the result, which the Usage screen, the subset sprite and awesemo_usage_get then read. Returns the first page of results, as awesemo_usage_get does. Can take a while on a large site.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true),
    )]
    #[RequiresPermission('accessCp')]
    #[RequiresPermission(Plugin::PERMISSION_MANAGE)]
    public function scanUsage(
        #[Schema(description: 'Only return icons the catalogue does not know.')]
        bool $unknownOnly = false,
        #[Schema(minimum: 1, maximum: 200)]
        int $limit = 50,
    ): array {
        $this->user(Plugin::PERMISSION_MANAGE);
        $this->ensureCatalog();

        try {
            $result = Plugin::getInstance()->usage->scan();
        } catch (Throwable $e) {
            throw new ToolCallException('The usage scan failed: '.$e->getMessage());
        }

        return $this->usage($result, $unknownOnly, $limit, 0);
    }

    /**
     * @return array<string, mixed>
     */
    #[McpTool(
        name: 'awesemo_catalog_build',
        description: 'Rebuilds the icon catalogue from the configured Font Awesome source (the one in Awesemo’s settings — never a URL from the caller). Needed after the version or kit changes, or when awesemo_health_check reports the catalogue stale. Without force, a catalogue that is already built for the current source is left alone.',
        annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: true),
    )]
    #[RequiresPermission('accessCp')]
    #[RequiresPermission(Plugin::PERMISSION_MANAGE)]
    public function buildCatalog(
        #[Schema(description: 'Download and rebuild even when a catalogue for this source already exists.')]
        bool $force = false,
    ): array {
        $this->user(Plugin::PERMISSION_MANAGE);
        $plugin = Plugin::getInstance();

        try {
            $summary = $plugin->catalog->build(null, $force);
        } catch (Throwable $e) {
            throw new ToolCallException('The catalogue could not be built: '.$e->getMessage());
        }

        $info = $plugin->catalog->info();

        return [
            'built' => (bool) $info['built'],
            'version' => $info['version'] !== '' ? $info['version'] : null,
            'icons' => (int) $info['icons'],
            'hasPathData' => (bool) $info['hasPaths'],
            'builtFrom' => $info['from'] !== '' ? $info['from'] : null,
            'summary' => $summary,
        ];
    }

    // -------------------------------------------------------------------------

    /**
     * The actor, with the permissions the control panel would ask for.
     */
    private function user(?string $permission = null): CraftUser
    {
        $user = $this->actor->user();

        if (! $user->can('accessCp') || ($permission !== null && ! $user->can($permission))) {
            throw new ToolCallException('You don’t have permission to do that.');
        }

        return $user;
    }

    /**
     * The picker builds a missing catalogue on first use; so does every tool that reads one.
     */
    private function ensureCatalog(): void
    {
        $catalog = Plugin::getInstance()->catalog;

        if (! $catalog->getIsBuilt() && ! $catalog->ensureBuilt()) {
            throw new ToolCallException('There is no icon catalogue yet, and building one failed. Run awesemo_health_check to see why.');
        }
    }

    /**
     * Names close to one that matched nothing: the picker's own ranking first, and when that
     * finds nothing — a typo like `usr` is not a substring of anything — the nearest names by
     * edit distance.
     *
     * @return string[]
     */
    private function suggest(string $name): array
    {
        if ($name === '') {
            return [];
        }

        $plugin = Plugin::getInstance();
        $found = array_map(static fn (IconDefinition $d) => $d->name, $plugin->icons->search($name, [], 5)['icons']);

        if ($found !== []) {
            return array_values($found);
        }

        $distances = [];
        $limit = max(2, intdiv(strlen($name), 3));

        foreach (array_keys($plugin->catalog->runtime()['i'] ?? []) as $candidate) {
            $distance = levenshtein($name, (string) $candidate);

            if ($distance <= $limit) {
                $distances[(string) $candidate] = $distance;
            }
        }

        asort($distances);

        return array_slice(array_keys($distances), 0, 5);
    }

    /**
     * How an input reached the icon it resolved to.
     */
    private function resolvedFrom(string $asked, string $resolved, bool $custom): string
    {
        if ($custom) {
            return 'custom';
        }

        if ($asked === $resolved) {
            return 'name';
        }

        return Plugin::getInstance()->catalog->aliasTarget($asked) === $resolved ? 'alias' : 'legacy';
    }

    /**
     * @param  array<string, mixed>|null  $scan
     * @return array<string, mixed>
     */
    private function usage(?array $scan, bool $unknownOnly, int $limit, int $offset): array
    {
        if ($scan === null) {
            return ['scanned' => false, 'scannedAt' => null, 'total' => 0, 'count' => 0, 'nextOffset' => null, 'unknown' => [], 'icons' => []];
        }

        $icons = [];

        foreach ((array) ($scan['icons'] ?? []) as $key => $entry) {
            if ($unknownOnly && ($entry['known'] ?? false)) {
                continue;
            }

            $icons[] = [
                'key' => (string) $key,
                'name' => (string) ($entry['name'] ?? ''),
                'style' => (string) ($entry['style'] ?? ''),
                'known' => (bool) ($entry['known'] ?? false),
                'count' => (int) ($entry['count'] ?? 0),
                'places' => array_values(array_map(static fn ($place) => [
                    'type' => (string) ($place['type'] ?? ''),
                    'location' => (string) ($place['location'] ?? ''),
                    'label' => (string) ($place['label'] ?? ''),
                    'count' => (int) ($place['count'] ?? 1),
                ], (array) ($entry['places'] ?? []))),
            ];
        }

        $limit = max(1, min(200, $limit));
        $offset = max(0, $offset);
        $total = count($icons);
        $page = array_slice($icons, $offset, $limit);
        $next = $offset + count($page);

        return [
            'scanned' => true,
            'scannedAt' => isset($scan['scannedAt']) ? gmdate('c', (int) $scan['scannedAt']) : null,
            'templates' => (int) ($scan['templates'] ?? 0),
            'elements' => (int) ($scan['elements'] ?? 0),
            'unknown' => array_values((array) ($scan['unknown'] ?? [])),
            'total' => $total,
            'count' => count($page),
            'nextOffset' => $next < $total ? $next : null,
            'icons' => $page,
        ];
    }
}
