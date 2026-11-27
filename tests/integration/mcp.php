<?php
/**
 * Awesemo MCP checks (Craft 5.12.1+).
 *
 * Run inside the plugin-testing container, from the site root:
 *
 *     docker exec -w /var/www/html ddev-plugin-testing-web php /var/www/craft-awesemo/tests/integration/mcp.php
 *
 * Talks to Craft's real MCP server: `php craft mcp/serve` as a subprocess over stdio, the way a
 * desktop client does, as an admin and as a user without control panel access. Builds a throwaway
 * channel carrying the harness's `awesemoIcon` and `awesemoIcons` fields so core's own
 * `elements_*` tools can be checked reading and writing them. The channel is deleted on the way
 * out, and project config is written back to YAML at both ends so the subprocess and later web
 * requests see the same schema this process does.
 */

$root = getcwd();
require $root . '/bootstrap.php';

/** @var craft\console\Application $app */
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';

use craft\elements\Entry;
use craft\elements\User;
use craft\fieldlayoutelements\CustomField;
use craft\fieldlayoutelements\entries\EntryTitleField;
use craft\models\EntryType;
use craft\models\FieldLayout;
use craft\models\FieldLayoutTab;
use craft\models\Section;
use craft\models\Section_SiteSettings;
use justinholtweb\awesemo\fields\IconField;
use justinholtweb\awesemo\fields\IconsField;
use justinholtweb\awesemo\models\Icon;
use justinholtweb\awesemo\Plugin;

$passed = 0;
$failed = 0;

function check(string $label, callable $test): void
{
    global $passed, $failed;

    try {
        $result = $test();

        if ($result === true) {
            $passed++;
            echo "  ✓ $label\n";

            return;
        }

        $failed++;
        echo "  ✗ $label\n    " . (is_string($result) ? $result : 'returned ' . var_export($result, true)) . "\n";
    } catch (Throwable $e) {
        $failed++;
        echo "  ✗ $label\n    " . get_class($e) . ': ' . $e->getMessage() . "\n    " . $e->getFile() . ':' . $e->getLine() . "\n";
    }
}

function section(string $title): void
{
    echo "\n$title\n";
}

/**
 * One MCP session: initialise, send every request, return the responses keyed by id.
 *
 * @param array<int, array{0: string, 1: array<string, mixed>}> $requests id => [method, params]
 * @return array<int, array<string, mixed>>
 */
function mcp(string $user, array $requests): array
{
    $lines = [
        ['jsonrpc' => '2.0', 'id' => 0, 'method' => 'initialize', 'params' => [
            'protocolVersion' => '2025-06-18',
            'capabilities' => (object)[],
            'clientInfo' => ['name' => 'awesemo-checks', 'version' => '1'],
        ]],
        ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'],
    ];

    foreach ($requests as $id => [$method, $params]) {
        $lines[] = ['jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => (object)$params];
    }

    $process = proc_open(
        [PHP_BINARY, getcwd() . '/craft', 'mcp/serve', '--user=' . $user],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
    );

    if (!is_resource($process)) {
        throw new RuntimeException('Could not start mcp/serve.');
    }

    foreach ($lines as $line) {
        fwrite($pipes[0], json_encode($line) . "\n");
    }

    // Read until every request has answered, then hang up.
    $responses = [];
    $deadline = time() + 120;
    stream_set_blocking($pipes[1], false);
    $buffer = '';

    while (count($responses) < count($requests) + 1 && time() < $deadline) {
        $chunk = fread($pipes[1], 65536);

        if ($chunk === '' || $chunk === false) {
            usleep(50000);
            continue;
        }

        $buffer .= $chunk;

        while (($newline = strpos($buffer, "\n")) !== false) {
            $message = json_decode(substr($buffer, 0, $newline), true);
            $buffer = substr($buffer, $newline + 1);

            if (is_array($message) && array_key_exists('id', $message)) {
                $responses[(int)$message['id']] = $message;
            }
        }
    }

    fclose($pipes[0]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_terminate($process);
    proc_close($process);

    return $responses;
}

/** A tool result's structured content, or a readable reason it has none. */
function result(array $response): array|string
{
    if (isset($response['error'])) {
        return 'JSON-RPC error: ' . json_encode($response['error']);
    }

    if (($response['result']['isError'] ?? false) === true) {
        return 'tool error: ' . ($response['result']['content'][0]['text'] ?? '?');
    }

    return $response['result']['structuredContent'] ?? 'no structuredContent: ' . json_encode($response);
}

/** Every tool name a user can see, following `nextCursor`. */
function toolNames(string $user): array
{
    $names = [];
    $cursor = null;

    for ($page = 0; $page < 10; $page++) {
        $response = mcp($user, [1 => ['tools/list', $cursor !== null ? ['cursor' => $cursor] : []]])[1] ?? [];

        foreach ($response['result']['tools'] ?? [] as $tool) {
            $names[] = $tool['name'];
        }

        $cursor = $response['result']['nextCursor'] ?? null;

        if ($cursor === null) {
            break;
        }
    }

    return $names;
}

$plugin = Plugin::getInstance();
$entries = Craft::$app->getEntries();
$projectConfig = Craft::$app->getProjectConfig();
$handle = 'awesemoMcpFixture';

if (!Plugin::mcpAvailable()) {
    echo 'This harness runs Craft ' . Craft::$app->getVersion() . '; the MCP checks need ' . Plugin::MCP_MIN_CRAFT_VERSION . " or later.\n";
    exit(0);
}

$teardown = function() use ($entries, $projectConfig, $handle): void {
    if ($section = $entries->getSectionByHandle($handle)) {
        $entries->deleteSection($section);
    }

    if ($type = $entries->getEntryTypeByHandle($handle)) {
        $entries->deleteEntryType($type);
    }

    $projectConfig->saveModifiedConfigData();
    $projectConfig->writeYamlFiles(true);
};

$teardown();

// -----------------------------------------------------------------------------
section('Fixture');

$iconField = Craft::$app->getFields()->getFieldByHandle('awesemoIcon');
$iconsField = Craft::$app->getFields()->getFieldByHandle('awesemoIcons');
$admin = User::find()->admin(true)->status(null)->orderBy(['id' => SORT_ASC])->one();
$outsider = User::find()->admin(false)->status(null)->all();
$outsider = array_values(array_filter($outsider, static fn(User $u) => !$u->can('accessCp')))[0] ?? null;

if (!$iconField instanceof IconField || !$iconsField instanceof IconsField || $admin === null) {
    echo "The harness needs the awesemoIcon and awesemoIcons fields and an admin.\n";
    exit(1);
}

if (!$plugin->catalog->getIsBuilt()) {
    $plugin->catalog->build(null, true);
}

$entryType = new EntryType(['name' => 'Awesemo MCP Fixture', 'handle' => $handle, 'hasTitleField' => true]);
$layout = new FieldLayout(['type' => Entry::class]);
$tab = new FieldLayoutTab(['name' => 'Content', 'layout' => $layout]);
$tab->setElements([new EntryTitleField(), new CustomField($iconField), new CustomField($iconsField)]);
$layout->setTabs([$tab]);
$entryType->setFieldLayout($layout);

$section = new Section(['name' => 'Awesemo MCP Fixture', 'handle' => $handle, 'type' => Section::TYPE_CHANNEL]);
$siteSettings = [];

foreach (Craft::$app->getSites()->getAllSites() as $site) {
    $siteSettings[$site->id] = new Section_SiteSettings(['siteId' => $site->id, 'hasUrls' => false]);
}

$section->setSiteSettings($siteSettings);

try {
    if (!$entries->saveEntryType($entryType)) {
        throw new RuntimeException('entry type: ' . json_encode($entryType->getErrors()));
    }

    $section->setEntryTypes([$entryType]);

    if (!$entries->saveSection($section)) {
        throw new RuntimeException('section: ' . json_encode($section->getErrors()));
    }

    $projectConfig->saveModifiedConfigData();
    $projectConfig->writeYamlFiles(true);

    $entry = new Entry(['sectionId' => $section->id, 'typeId' => $entryType->id, 'title' => 'MCP icons']);
    $entry->setFieldValue('awesemoIcon', ['name' => 'user', 'style' => 'regular']);
    $entry->setFieldValue('awesemoIcons', ['fab fa-github']);

    if (!Craft::$app->getElements()->saveElement($entry)) {
        throw new RuntimeException('entry: ' . json_encode($entry->getErrors()));
    }

    echo "  · channel, entry type and entry #{$entry->id} created\n";
} catch (Throwable $e) {
    echo "Couldn’t build the fixture — " . $e->getMessage() . "\n";
    $teardown();
    exit(1);
}

$reload = static function() use ($entry): Entry {
    Craft::$app->getElements()->invalidateCachesForElement($entry);

    return Entry::find()->id($entry->id)->status(null)->one();
};

$tools = [
    'awesemo_status', 'awesemo_icons_search', 'awesemo_icon_get', 'awesemo_categories_list',
    'awesemo_health_check', 'awesemo_usage_get', 'awesemo_usage_scan', 'awesemo_catalog_build',
];

// -----------------------------------------------------------------------------
section('Discovery');

$adminTools = toolNames((string)$admin->id);

check('an admin sees all eight Awesemo tools', function() use ($adminTools, $tools) {
    $missing = array_diff($tools, $adminTools);

    return $missing === [] ?: 'missing: ' . implode(', ', $missing);
});

check('a user without control panel access sees none of them', function() use ($outsider, $tools) {
    if ($outsider === null) {
        return true;
    }

    $visible = array_intersect($tools, toolNames((string)$outsider->id));

    return $visible === [] ?: 'visible: ' . implode(', ', $visible);
});

check('the server instructions tell an agent how to insert an icon', function() use ($admin) {
    $init = mcp((string)$admin->id, [])[0] ?? [];

    return str_contains((string)($init['result']['instructions'] ?? ''), 'awesemo_icon_get') ?: 'not in the instructions';
});

// -----------------------------------------------------------------------------
section('Awesemo’s tools');

$r = mcp((string)$admin->id, [
    1 => ['tools/call', ['name' => 'awesemo_status', 'arguments' => []]],
    2 => ['tools/call', ['name' => 'awesemo_icons_search', 'arguments' => ['query' => 'user', 'limit' => 5]]],
    3 => ['tools/call', ['name' => 'awesemo_icon_get', 'arguments' => ['icon' => 'fa fa-thumbs-o-up']]],
    4 => ['tools/call', ['name' => 'awesemo_icon_get', 'arguments' => ['icon' => 'usr']]],
    5 => ['tools/call', ['name' => 'awesemo_icon_get', 'arguments' => ['icon' => 'brands:github', 'mode' => 'svg', 'label' => 'GitHub']]],
    6 => ['tools/call', ['name' => 'awesemo_categories_list', 'arguments' => []]],
    7 => ['tools/call', ['name' => 'awesemo_health_check', 'arguments' => ['includePassing' => true]]],
    8 => ['tools/call', ['name' => 'awesemo_usage_get', 'arguments' => ['limit' => 1]]],
    9 => ['tools/call', ['name' => 'awesemo_icon_get', 'arguments' => ['icon' => 'user', 'size' => 'huge']]],
    10 => ['tools/call', ['name' => 'awesemo_catalog_build', 'arguments' => []]],
    11 => ['tools/call', ['name' => 'awesemo_icons_search', 'arguments' => ['category' => 'Animals', 'limit' => 100]]],
]);

check('status reports the installed version and a built catalogue', function() use ($r, $plugin) {
    $s = result($r[1] ?? []);

    return is_array($s) && $s['catalog']['built'] === true && $s['version'] === $plugin->catalog->info()['version'] && $s['catalog']['icons'] > 1000
        ?: json_encode($s);
});

check('search ranks the exact name first and hands back a usable key', function() use ($r) {
    $s = result($r[2] ?? []);

    return is_array($s) && ($s['icons'][0]['name'] ?? null) === 'user' && ($s['icons'][0]['key'] ?? null) === 'solid:user' && $s['nextOffset'] === 5
        ?: json_encode($s);
});

check('a Font Awesome 4 name resolves to its modern icon, with the editor’s exact markup', function() use ($r) {
    $s = result($r[3] ?? []);

    return is_array($s) && $s['found'] === true && $s['resolvedFrom'] === 'legacy'
        && $s['icon']['key'] === 'regular:thumbs-up'
        && $s['icon']['fieldValue'] === ['name' => 'thumbs-up', 'style' => 'regular', 'family' => 'classic']
        && $s['icon']['richText'] === '<i class="fa-regular fa-thumbs-up" data-awesemo="regular:thumbs-up" aria-hidden="true"></i>'
        ?: json_encode($s);
});

check('a typo is not found, and the right name is suggested', function() use ($r) {
    $s = result($r[4] ?? []);

    return is_array($s) && $s['found'] === false && in_array('user', $s['suggestions'], true) ?: json_encode($s);
});

check('html renders in the asked-for mode with an accessible name', function() use ($r) {
    $s = result($r[5] ?? []);
    $html = is_array($s) ? (string)$s['html'] : '';

    return str_starts_with($html, '<svg') && str_contains($html, 'GitHub') && !str_contains($html, 'aria-hidden="true"') ?: $html;
});

check('categories and styles come from the catalogue', function() use ($r) {
    $s = result($r[6] ?? []);

    return is_array($s) && in_array('Animals', $s['categories'], true) && in_array('brands', $s['styles'], true) ?: json_encode($s);
});

check('a category filter only returns icons in that category', function() use ($r) {
    $s = result($r[11] ?? []);

    if (!is_array($s) || $s['count'] === 0) {
        return json_encode($s);
    }

    foreach ($s['icons'] as $icon) {
        if (!in_array('Animals', $icon['categories'], true)) {
            return $icon['name'] . ' is not an animal';
        }
    }

    return true;
});

check('health lists every check, with levels', function() use ($r) {
    $s = result($r[7] ?? []);

    return is_array($s) && $s['issues'] !== [] && in_array($s['issues'][0]['level'], ['error', 'warning', 'note', 'ok'], true) ?: json_encode($s);
});

check('usage pages through the last scan', function() use ($r) {
    $s = result($r[8] ?? []);

    return is_array($s) && ($s['scanned'] === false || ($s['count'] <= 1 && isset($s['icons']))) ?: json_encode($s);
});

check('a value outside a schema enum is refused before the tool runs', function() use ($r) {
    return ($r[9]['error']['code'] ?? null) === -32602 ?: json_encode($r[9] ?? null);
});

check('a build without force leaves a built catalogue alone and reports it', function() use ($r) {
    $s = result($r[10] ?? []);

    return is_array($s) && $s['built'] === true && $s['icons'] > 1000 ?: json_encode($s);
});

// -----------------------------------------------------------------------------
section('Icon fields through core’s element tools');

$r = mcp((string)$admin->id, [
    1 => ['tools/call', ['name' => 'elements_field_schema', 'arguments' => ['type' => 'entries', 'id' => $entry->id]]],
    2 => ['tools/call', ['name' => 'elements_get', 'arguments' => ['type' => 'entries', 'id' => $entry->id, 'fields' => ['awesemoIcon', 'awesemoIcons']]]],
]);

check('the field schema is an icon object, not a bare string', function() use ($r) {
    $s = result($r[1] ?? []);
    $schema = is_array($s) ? json_encode($s) : (string)$s;

    return str_contains($schema, '"awesemoIcon"') && str_contains($schema, '"name"') && str_contains($schema, 'fa-thumbs-o-up') ?: substr($schema, 0, 600);
});

check('elements_get returns icons as objects with their key and classes', function() use ($r) {
    $s = result($r[2] ?? []);
    $element = is_array($s) ? ($s['element'] ?? $s) : [];
    $icon = $element['awesemoIcon'] ?? null;
    $icons = $element['awesemoIcons'] ?? null;

    return is_array($icon) && $icon['key'] === 'regular:user' && $icon['classes'] === 'fa-regular fa-user'
        && is_array($icons) && ($icons[0]['key'] ?? null) === 'brands:github'
        ?: json_encode($s);
});

$r = mcp((string)$admin->id, [
    1 => ['tools/call', ['name' => 'elements_update', 'arguments' => [
        'type' => 'entries',
        'id' => $entry->id,
        'fields' => [
            'awesemoIcon' => ['name' => 'fa fa-thumbs-o-up'],
            'awesemoIcons' => [['name' => 'github', 'style' => 'brands'], ['name' => 'fa-solid fa-star']],
        ],
    ]]],
]);

check('elements_update takes any spelling and stores the resolved icon', function() use ($r, $reload) {
    $s = result($r[1] ?? []);

    if (!is_array($s)) {
        return $s;
    }

    $fresh = $reload();
    $icon = $fresh->getFieldValue('awesemoIcon');
    $keys = array_map(static fn(Icon $i) => $i->getKey(), $fresh->getFieldValue('awesemoIcons'));

    return $icon instanceof Icon && $icon->getKey() === 'regular:thumbs-up' && $keys === ['brands:github', 'solid:star']
        ?: ($icon?->getKey() ?? 'null') . ' / ' . implode(', ', $keys);
});

$r = mcp((string)$admin->id, [
    1 => ['tools/call', ['name' => 'elements_update', 'arguments' => [
        'type' => 'entries',
        'id' => $entry->id,
        'fields' => ['awesemoIcon' => ['name' => 'definitely-not-an-icon']],
    ]]],
]);

check('an icon that does not exist is refused, by name, and nothing is saved', function() use ($r, $reload) {
    $text = json_encode($r[1] ?? []);
    $kept = $reload()->getFieldValue('awesemoIcon')?->getKey();

    return str_contains($text, 'definitely-not-an-icon') && $kept === 'regular:thumbs-up' ?: $text . ' / kept ' . $kept;
});

// -----------------------------------------------------------------------------
section('Cleanup');

$teardown();

check('the fixture channel is gone', function() use ($entries, $handle) {
    return $entries->getSectionByHandle($handle) === null && $entries->getEntryTypeByHandle($handle) === null
        ?: 'the fixture survived';
});

echo "\n";
echo $failed === 0
    ? "All $passed checks passed.\n"
    : "$passed passed, $failed FAILED.\n";

exit($failed === 0 ? 0 : 1);
