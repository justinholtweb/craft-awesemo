<?php

declare(strict_types=1);

use CraftCms\Cms\Cms;
use CraftCms\Cms\Mcp\CapabilityRegistry;
use CraftCms\Cms\Mcp\McpActor;
use CraftCms\Cms\User\Elements\User;
use Illuminate\Http\Request;
use JustinHoltWeb\Awesemo\Mcp\AwesemoTools;
use JustinHoltWeb\Awesemo\Plugin;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Exception\ToolCallException;

beforeEach(fn () => awesemo());

/** MCP reads the user from Craft's auth guard; outside HTTP the request has no resolver. */
function mcpAs(object $test, User $user): AwesemoTools
{
    $test->actingAs($user, Cms::config()->authGuard);
    $request = Request::create('/');
    $request->setUserResolver(fn () => $user);
    app()->instance(McpActor::class, new McpActor($request));

    return app(AwesemoTools::class);
}

const AWESEMO_TOOLS = [
    'awesemo_status', 'awesemo_icons_search', 'awesemo_icon_get', 'awesemo_categories_list',
    'awesemo_health_check', 'awesemo_usage_get', 'awesemo_usage_scan', 'awesemo_catalog_build',
];

it('keeps the tool names Awesemo 5.2 published', function () {
    $names = [];

    foreach ((new ReflectionClass(AwesemoTools::class))->getMethods() as $method) {
        foreach ($method->getAttributes(McpTool::class) as $attribute) {
            $names[] = $attribute->newInstance()->name;
        }
    }

    sort($names);
    $expected = AWESEMO_TOOLS;
    sort($expected);

    expect($names)->toBe($expected);
});

it('registers the tools on Craft’s MCP server', function () {
    $tools = array_keys(app(CapabilityRegistry::class)->definitions()->getTools());

    expect($tools)->toContain(...AWESEMO_TOOLS);
});

it('reports the installed version and the catalogue', function () {
    $status = mcpAs($this, testUser('mcp-admin', admin: true))->status();

    expect($status['catalog']['built'])->toBeTrue()
        ->and($status['catalog']['icons'])->toBeGreaterThan(1000)
        ->and($status['source'])->toBe(awesemo()->sources->getSource()->type)
        ->and($status)->toHaveKeys(['version', 'mode', 'cssUrls', 'customIcons']);
});

it('searches, ranked like the picker, with a usable key', function () {
    $result = mcpAs($this, testUser('mcp-admin', admin: true))->searchIcons('user', limit: 5);

    expect($result['icons'][0])->toMatchArray(['name' => 'user', 'key' => 'solid:user'])
        ->and($result['nextOffset'])->toBe(5);
});

it('resolves a Font Awesome 4 name, with the editor’s exact markup and the field value', function () {
    $result = mcpAs($this, testUser('mcp-admin', admin: true))->getIcon('fa fa-thumbs-o-up');

    expect($result['found'])->toBeTrue()
        ->and($result['resolvedFrom'])->toBe('legacy')
        ->and($result['icon']['fieldValue'])->toBe(['name' => 'thumbs-up', 'style' => 'regular', 'family' => 'classic'])
        ->and($result['icon']['richText'])->toBe('<i class="fa-regular fa-thumbs-up" data-awesemo="regular:thumbs-up" aria-hidden="true"></i>');
});

it('suggests the right name for a typo', function () {
    $result = mcpAs($this, testUser('mcp-admin', admin: true))->getIcon('usr');

    expect($result['found'])->toBeFalse()
        ->and($result['suggestions'])->toContain('user');
});

it('renders in the asked-for mode, with an accessible name', function () {
    $html = mcpAs($this, testUser('mcp-admin', admin: true))->getIcon('brands:github', mode: 'svg', label: 'GitHub')['html'];

    expect($html)->toStartWith('<svg')->toContain('GitHub')->not->toContain('aria-hidden="true"');
});

it('lists categories and styles, and filters a search by category', function () {
    $tools = mcpAs($this, testUser('mcp-admin', admin: true));
    $lists = $tools->listCategories();
    $animals = $tools->searchIcons(category: 'Animals', limit: 20)['icons'];

    expect($lists['categories'])->toContain('Animals')
        ->and($lists['styles'])->toContain('brands')
        ->and($animals)->not->toBeEmpty()
        ->and(array_filter($animals, fn ($icon) => ! in_array('Animals', $icon['categories'], true)))->toBe([]);
});

it('runs the health checks and reads usage', function () {
    $tools = mcpAs($this, testUser('mcp-admin', admin: true));
    $health = $tools->healthCheck(includePassing: true);
    $scan = $tools->scanUsage(limit: 1);

    expect($health['issues'])->not->toBeEmpty()
        ->and($health['issues'][0])->not->toHaveKey('actionUrl')
        ->and($scan['scanned'])->toBeTrue()
        ->and($tools->getUsage(limit: 1)['scanned'])->toBeTrue();
});

it('leaves a built catalogue alone without force', function () {
    $result = mcpAs($this, testUser('mcp-admin', admin: true))->buildCatalog();

    expect($result['built'])->toBeTrue()->and($result['icons'])->toBeGreaterThan(1000);
});

it('lets a control panel user look icons up, as the picker does, and nothing more', function () {
    $tools = mcpAs($this, testUser('mcp-author', permissions: ['accessCp']));

    expect($tools->getIcon('user')['found'])->toBeTrue()
        ->and(fn () => $tools->status())->toThrow(ToolCallException::class)
        ->and(fn () => $tools->healthCheck())->toThrow(ToolCallException::class)
        ->and(fn () => $tools->buildCatalog())->toThrow(ToolCallException::class);
});

it('needs Manage the catalogue to build or scan', function () {
    $tools = mcpAs($this, testUser('mcp-viewer', permissions: ['accessCp', 'accessPlugin-awesemo']));

    expect($tools->status()['catalog']['built'])->toBeTrue()
        ->and(fn () => $tools->buildCatalog())->toThrow(ToolCallException::class)
        ->and(fn () => $tools->scanUsage())->toThrow(ToolCallException::class);

    $manager = mcpAs($this, testUser('mcp-manager', permissions: ['accessCp', 'accessPlugin-awesemo', Plugin::PERMISSION_MANAGE]));

    expect($manager->buildCatalog()['built'])->toBeTrue();
});

it('refuses a user without control panel access entirely', function () {
    $tools = mcpAs($this, testUser('mcp-outsider'));

    expect(fn () => $tools->getIcon('user'))->toThrow(ToolCallException::class)
        ->and(fn () => $tools->searchIcons('user'))->toThrow(ToolCallException::class);
});
