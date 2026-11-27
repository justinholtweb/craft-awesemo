<?php
/**
 * Awesemo GraphQL checks.
 *
 * Run inside the plugin-testing container, from the site root:
 *
 *     docker exec -w /var/www/html ddev-plugin-testing-web php /var/www/craft-awesemo/tests/integration/graphql.php
 *
 * Builds a throwaway channel whose entry type carries the harness's `awesemoIcon` and
 * `awesemoIcons` fields, saves one entry, and runs real queries through Craft's own
 * `Gql::executeQuery()` — once with a schema that can read the channel and once with one that
 * cannot. The channel and its entry type are deleted on the way out, in this process, and project
 * config is written back to YAML at both ends so web requests do not 503 on a mismatch.
 */

$root = getcwd();
require $root . '/bootstrap.php';

/** @var craft\console\Application $app */
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';

use craft\elements\Entry;
use craft\fieldlayoutelements\CustomField;
use craft\fieldlayoutelements\entries\EntryTitleField;
use craft\helpers\StringHelper;
use craft\models\EntryType;
use craft\models\FieldLayout;
use craft\models\FieldLayoutTab;
use craft\models\GqlSchema;
use craft\models\Section;
use craft\models\Section_SiteSettings;
use justinholtweb\awesemo\fields\IconField;
use justinholtweb\awesemo\fields\IconsField;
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

$plugin = Plugin::getInstance();
$entries = Craft::$app->getEntries();
$projectConfig = Craft::$app->getProjectConfig();
$handle = 'awesemoGqlFixture';

// A result cached by a previous run would answer for an entry that no longer exists.
Craft::$app->getConfig()->getGeneral()->enableGraphqlCaching = false;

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

// A previous run that died half way leaves its channel behind.
$teardown();

// -----------------------------------------------------------------------------
section('Fixture');

$iconField = Craft::$app->getFields()->getFieldByHandle('awesemoIcon');
$iconsField = Craft::$app->getFields()->getFieldByHandle('awesemoIcons');

if (!$iconField instanceof IconField || !$iconsField instanceof IconsField) {
    echo "The harness needs the awesemoIcon and awesemoIcons fields.\n";
    exit(1);
}

if (!$plugin->catalog->getIsBuilt()) {
    $plugin->catalog->build(null, true);
}

$entryType = new EntryType([
    'name' => 'Awesemo GraphQL Fixture',
    'handle' => $handle,
    'hasTitleField' => true,
]);
$layout = new FieldLayout(['type' => Entry::class]);
$tab = new FieldLayoutTab(['name' => 'Content', 'layout' => $layout]);
$tab->setElements([
    new EntryTitleField(),
    new CustomField($iconField),
    new CustomField($iconsField),
]);
$layout->setTabs([$tab]);
$entryType->setFieldLayout($layout);

$section = new Section([
    'name' => 'Awesemo GraphQL Fixture',
    'handle' => $handle,
    'type' => Section::TYPE_CHANNEL,
]);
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

    $entry = new Entry([
        'sectionId' => $section->id,
        'typeId' => $entryType->id,
        'title' => 'GraphQL icons',
    ]);
    $entry->setFieldValue('awesemoIcon', ['name' => 'user', 'style' => 'regular', 'options' => ['size' => '2x']]);
    $entry->setFieldValue('awesemoIcons', ['fab fa-github', 'solid:star']);

    if (!Craft::$app->getElements()->saveElement($entry)) {
        throw new RuntimeException('entry: ' . json_encode($entry->getErrors()));
    }

    echo "  · channel, entry type and entry #{$entry->id} created\n";
} catch (Throwable $e) {
    echo "Couldn’t build the fixture — " . $e->getMessage() . "\n";
    $teardown();
    exit(1);
}

$gql = Craft::$app->getGql();
$typeName = Entry::gqlTypeName($entryType);

$allowed = new GqlSchema([
    'name' => 'Awesemo can read',
    'scope' => ["sections.{$section->uid}:read", "sections.{$section->uid}:save", 'awesemoIcons:read'],
    'uid' => StringHelper::UUID(),
]);
// Fresh UIDs: Craft keys its GraphQL result cache by schema UID, and UID-less schemas share one.
$denied = new GqlSchema(['name' => 'Awesemo cannot read', 'scope' => [], 'uid' => StringHelper::UUID()]);

$run = function(GqlSchema $schema, string $selection) use ($gql, $handle, $typeName): array {
    return $gql->executeQuery(
        $schema,
        '{ entries(section: "' . $handle . '") { ... on ' . $typeName . ' { ' . $selection . ' } } }',
    );
};

$iconOf = function(array $result): ?array {
    return $result['data']['entries'][0]['awesemoIcon'] ?? null;
};

// -----------------------------------------------------------------------------
section('GraphQL — a schema that cannot read the channel');

// First, while the type registry is still empty: Craft builds it per active schema, and a schema
// built for a reader would otherwise still be lying around for the non-reader.
check('a schema without the channel gets no icons at all', function() use ($gql, $denied, $handle, $typeName) {
    $plain = $gql->executeQuery($denied, '{ entries(section: "' . $handle . '") { id } }');

    // Craft answers with no `entries` at all — an error, or in some configurations an empty
    // `data` — and either way nothing from the channel.
    if (!empty($plain['data']['entries'])) {
        return 'entries were readable: ' . json_encode($plain);
    }

    try {
        $typed = $gql->executeQuery($denied, '{ entries(section: "' . $handle . '") { ... on ' . $typeName . ' { awesemoIcon { name svg } } } }');
    } catch (craft\errors\GqlException $e) {
        // The entry type is not in this schema at all, so there is nothing to resolve an icon on.
        return str_contains($e->getMessage(), 'unregistered type') ?: $e->getMessage();
    }

    return empty($typed['data']['entries']) ?: json_encode($typed);
});

check('a schema without the awesemoIcons scope has no catalogue queries', function() use ($gql, $denied) {
    // As above: Craft answers an unknown field with an error or with an empty `data`, and either
    // way nothing from the catalogue.
    foreach (['awesemoIcon' => '{ awesemoIcon(icon: "user") { name } }', 'awesemoIcons' => '{ awesemoIcons { name } }', 'awesemoDelivery' => '{ awesemoDelivery { mode } }'] as $field => $query) {
        $result = $gql->executeQuery($denied, $query);

        if (!empty($result['data'][$field])) {
            return $query . ' answered: ' . json_encode($result);
        }
    }

    return true;
});

// The reader's schema has to be built from scratch, not layered onto the one above.
$gql->flushCaches();

// -----------------------------------------------------------------------------
section('GraphQL — the Icon field');

check('the field resolves to an AwesemoIcon with name, style, family and key', function() use ($run, $allowed, $iconOf) {
    $result = $run($allowed, 'awesemoIcon { name style family key label custom available }');
    $icon = $iconOf($result);

    return $icon === [
        'name' => 'user',
        'style' => 'regular',
        'family' => 'classic',
        'key' => 'regular:user',
        'label' => 'User',
        'custom' => false,
        'available' => true,
    ] ?: json_encode($result);
});

check('classes follow the installed version', function() use ($run, $allowed, $iconOf, $plugin) {
    $icon = $iconOf($run($allowed, 'awesemoIcon { classes }'));
    $expected = $plugin->sources->getSource()->major >= 6 ? 'fa-regular fa-user' : 'far fa-user';

    return ($icon['classes'] ?? null) === $expected ?: json_encode($icon);
});

check('unicode is the hex code point, glyph the character', function() use ($run, $allowed, $iconOf) {
    $icon = $iconOf($run($allowed, 'awesemoIcon { unicode glyph }'));

    return ($icon['unicode'] ?? null) === 'f007' && ($icon['glyph'] ?? null) === "\u{f007}" ?: json_encode($icon);
});

check('the author’s per-value options come back as JSON', function() use ($run, $allowed, $iconOf) {
    $icon = $iconOf($run($allowed, 'awesemoIcon { options }'));

    return json_decode((string)($icon['options'] ?? ''), true) === ['size' => '2x'] ?: json_encode($icon);
});

check('path data and viewBox for a front end that draws its own SVG', function() use ($run, $allowed, $iconOf) {
    $icon = $iconOf($run($allowed, 'awesemoIcon { viewBox paths }'));

    return preg_match('/^0 0 \d+ \d+$/', (string)($icon['viewBox'] ?? '')) === 1
        && count($icon['paths'] ?? []) === 1
        && preg_match('/^M[\d.\s,-]/', $icon['paths'][0]) === 1
        ?: json_encode($icon);
});

check('svg returns a complete <svg>, with the author’s size and no fallback', function() use ($run, $allowed, $iconOf) {
    $svg = (string)($iconOf($run($allowed, 'awesemoIcon { svg }'))['svg'] ?? '');

    return str_starts_with($svg, '<svg')
        && str_contains($svg, '<path')
        && str_contains($svg, 'fa-2x')
        && str_contains($svg, 'aria-hidden="true"')
        ?: $svg;
});

check('svg(format: "inner") returns just what goes inside one', function() use ($run, $allowed, $iconOf) {
    $svg = (string)($iconOf($run($allowed, 'awesemoIcon { svg(format: "inner") }'))['svg'] ?? '');

    return str_starts_with($svg, '<path') && !str_contains($svg, '<svg') ?: $svg;
});

check('svg with a label is an image, not hidden', function() use ($run, $allowed, $iconOf) {
    $svg = (string)($iconOf($run($allowed, 'awesemoIcon { svg(label: "Account", title: "Your account") }'))['svg'] ?? '');

    return str_contains($svg, 'role="img"') && str_contains($svg, 'aria-label="Account"')
        && str_contains($svg, '<title>Your account</title>') && !str_contains($svg, 'aria-hidden')
        ?: $svg;
});

check('an unknown svg format is a GraphQL error, not a guess', function() use ($run, $allowed) {
    $result = $run($allowed, 'awesemoIcon { svg(format: "png") }');

    return str_contains($result['errors'][0]['message'] ?? '', 'format must be one of') ?: json_encode($result);
});

check('html renders like {{ entry.icon }} — site mode, author’s options', function() use ($run, $allowed, $iconOf, $entry) {
    $html = (string)($iconOf($run($allowed, 'awesemoIcon { html }'))['html'] ?? '');
    $fresh = Entry::find()->id($entry->id)->status(null)->one();

    return $html !== '' && $html === (string)$fresh->getFieldValue('awesemoIcon') ?: $html;
});

check('html takes a mode, size, fixed width and animation', function() use ($run, $allowed, $iconOf) {
    $webfont = (string)($iconOf($run($allowed, 'awesemoIcon { html(mode: "webfont", size: "lg", fixedWidth: true, animation: "spin") }'))['html'] ?? '');
    $svg = (string)($iconOf($run($allowed, 'awesemoIcon { html(mode: "svg") }'))['html'] ?? '');

    return str_starts_with($webfont, '<i ') && str_contains($webfont, 'fa-lg') && str_contains($webfont, 'fa-fw')
        && str_contains($webfont, 'fa-spin') && str_starts_with($svg, '<svg')
        ?: $webfont . ' | ' . $svg;
});

check('the sprite mode references the sprite', function() use ($run, $allowed, $iconOf) {
    $html = (string)($iconOf($run($allowed, 'awesemoIcon { html(mode: "sprite") }'))['html'] ?? '');

    return str_contains($html, '<use href="') && str_contains($html, 'sprite.svg') ?: $html;
});

check('an unknown render mode is a GraphQL error', function() use ($run, $allowed) {
    $result = $run($allowed, 'awesemoIcon { html(mode: "png") }');

    return str_contains($result['errors'][0]['message'] ?? '', 'mode must be one of') ?: json_encode($result);
});

// -----------------------------------------------------------------------------
section('GraphQL — the Icons field');

check('the list keeps the author’s order', function() use ($run, $allowed) {
    $result = $run($allowed, 'awesemoIcons { key classes }');
    $keys = array_column($result['data']['entries'][0]['awesemoIcons'] ?? [], 'key');

    return $keys === ['brands:github', 'solid:star'] ?: json_encode($result);
});

check('every item is a full AwesemoIcon', function() use ($run, $allowed) {
    $result = $run($allowed, 'awesemoIcons { name svg(format: "inner") html(mode: "webfont") }');
    $items = $result['data']['entries'][0]['awesemoIcons'] ?? [];

    return count($items) === 2
        && str_starts_with((string)$items[0]['svg'], '<path')
        && str_contains((string)$items[0]['html'], 'fa-github')
        ?: json_encode($result);
});

check('both fields share one type', function() use ($run, $allowed) {
    $result = $run($allowed, 'awesemoIcon { __typename } awesemoIcons { __typename }');
    $entryData = $result['data']['entries'][0] ?? [];

    return ($entryData['awesemoIcon']['__typename'] ?? null) === 'AwesemoIcon'
        && ($entryData['awesemoIcons'][0]['__typename'] ?? null) === 'AwesemoIcon'
        ?: json_encode($result);
});

// -----------------------------------------------------------------------------
section('GraphQL — catalogue queries');

check('awesemoIcon resolves any spelling, legacy names included', function() use ($gql, $allowed) {
    $result = $gql->executeQuery($allowed, '{ a: awesemoIcon(icon: "fa fa-thumbs-o-up") { key classes styles categories } b: awesemoIcon(icon: "not-an-icon-at-all") { key } }');
    $a = $result['data']['a'] ?? null;

    return ($a['key'] ?? null) === 'regular:thumbs-up' && $a['classes'] === 'fa-regular fa-thumbs-up'
        && in_array('solid', $a['styles'], true) && in_array('Hands', $a['categories'], true)
        && array_key_exists('b', $result['data']) && $result['data']['b'] === null
        ?: json_encode($result);
});

check('awesemoIcons searches, ranks and pages like the picker', function() use ($gql, $allowed) {
    $first = $gql->executeQuery($allowed, '{ awesemoIcons(search: "user", limit: 3) { name key html(mode: "svg") } }');
    $second = $gql->executeQuery($allowed, '{ awesemoIcons(search: "user", limit: 3, offset: 3) { name } }');
    $icons = $first['data']['awesemoIcons'] ?? [];
    $next = $second['data']['awesemoIcons'] ?? [];

    return count($icons) === 3 && $icons[0]['key'] === 'solid:user' && str_starts_with((string)$icons[0]['html'], '<svg')
        && count($next) === 3 && array_intersect(array_column($icons, 'name'), array_column($next, 'name')) === []
        ?: json_encode([$first, $second]);
});

check('awesemoIcons filters by style and category', function() use ($gql, $allowed) {
    $result = $gql->executeQuery($allowed, '{ brands: awesemoIcons(style: "brands", limit: 5) { style } animals: awesemoIcons(category: "Animals", limit: 5) { categories } }');

    foreach ($result['data']['brands'] ?? [] as $icon) {
        if ($icon['style'] !== 'brands') {
            return json_encode($result);
        }
    }

    foreach ($result['data']['animals'] ?? [] as $icon) {
        if (!in_array('Animals', $icon['categories'], true)) {
            return json_encode($result);
        }
    }

    return !empty($result['data']['brands']) && !empty($result['data']['animals']) ?: json_encode($result);
});

check('awesemoIcons refuses a page size it would not serve', function() use ($gql, $allowed) {
    $result = $gql->executeQuery($allowed, '{ awesemoIcons(limit: 500) { name } }');

    return str_contains(json_encode($result['errors'] ?? []), 'limit') ?: json_encode($result);
});

check('awesemoDelivery says which version and which stylesheets', function() use ($gql, $allowed, $plugin) {
    $result = $gql->executeQuery($allowed, '{ awesemoDelivery { source version major mode cssUrls jsUrls } }');
    $d = $result['data']['awesemoDelivery'] ?? null;
    $source = $plugin->sources->getSource();

    return is_array($d) && $d['source'] === $source->type && $d['major'] === $source->major
        && $d['cssUrls'] === array_values($source->cssUrls) && $d['mode'] === $plugin->getSettings()->mode
        ?: json_encode($result);
});

// -----------------------------------------------------------------------------
section('GraphQL — mutations');

$mutationName = null;

foreach ($gql->executeQuery($allowed, '{ __schema { mutationType { fields { name } } } }')['data']['__schema']['mutationType']['fields'] ?? [] as $mutationField) {
    if (str_starts_with($mutationField['name'], 'save_') && str_ends_with($mutationField['name'], '_Entry') && str_contains($mutationField['name'], $handle)) {
        $mutationName = $mutationField['name'];
    }
}

check('a mutation sets an Icon field from any spelling, and the Icons field from a list', function() use ($gql, $allowed, $mutationName, $entry) {
    if ($mutationName === null) {
        return 'no save mutation for the fixture';
    }

    $result = $gql->executeQuery($allowed, 'mutation { ' . $mutationName . '(id: ' . $entry->id . ', awesemoIcon: { name: "fa fa-thumbs-o-up" }, awesemoIcons: [{ name: "github", style: "brands" }, { name: "star", options: "{\\"size\\":\\"2x\\"}" }]) { id } }');

    if (!empty($result['errors'])) {
        return json_encode($result['errors']);
    }

    Craft::$app->getElements()->invalidateCachesForElement($entry);
    $fresh = Entry::find()->id($entry->id)->status(null)->one();
    $icon = $fresh->getFieldValue('awesemoIcon');
    $icons = $fresh->getFieldValue('awesemoIcons');

    return $icon?->getKey() === 'regular:thumbs-up'
        && array_map(static fn($i) => $i->getKey(), $icons) === ['brands:github', 'solid:star']
        && ($icons[1]->forStorage()['options']['size'] ?? null) === '2x'
        ?: json_encode([$icon?->getKey(), array_map(static fn($i) => $i->forStorage(), $icons)]);
});

check('a mutation cannot store an event handler or free-form CSS in options', function() use ($gql, $allowed, $mutationName, $entry) {
    if ($mutationName === null) {
        return 'no save mutation for the fixture';
    }

    $hostile = json_encode(['onmouseover' => 'alert(1)', 'attributes' => ['onclick' => 'alert(2)'], 'color' => 'red;background:url(javascript:alert(3))', 'size' => 'lg']);
    $result = $gql->executeQuery($allowed, 'mutation { ' . $mutationName . '(id: ' . $entry->id . ', awesemoIcon: { name: "user", options: ' . json_encode($hostile) . ' }) { id } }');

    if (!empty($result['errors'])) {
        return json_encode($result['errors']);
    }

    Craft::$app->getElements()->invalidateCachesForElement($entry);
    $icon = Entry::find()->id($entry->id)->status(null)->one()->getFieldValue('awesemoIcon');
    $html = (string)$icon->render(['mode' => 'webfont']);

    return ($icon->forStorage()['options'] ?? null) === ['size' => 'lg'] && !str_contains($html, 'alert') && str_contains($html, 'fa-lg')
        ?: json_encode([$icon->forStorage(), $html]);
});

check('a mutation with an icon that does not exist fails, naming it', function() use ($gql, $allowed, $mutationName, $entry) {
    if ($mutationName === null) {
        return 'no save mutation for the fixture';
    }

    $result = $gql->executeQuery($allowed, 'mutation { ' . $mutationName . '(id: ' . $entry->id . ', awesemoIcon: { name: "definitely-not-an-icon" }) { id } }');

    return str_contains(json_encode($result['errors'] ?? []), 'definitely-not-an-icon') ?: json_encode($result);
});

// -----------------------------------------------------------------------------
section('Field validation — every writer, not just the picker');

check('an icon that does not exist is refused, by name', function() use ($entry, $iconField) {
    $entry->clearErrors();
    $entry->setFieldValue('awesemoIcon', 'definitely-not-an-icon');
    $iconField->validateIcons($entry);

    return str_contains(implode(' ', $entry->getErrors('awesemoIcon')), 'definitely-not-an-icon') ?: json_encode($entry->getErrors());
});

check('real icons, legacy names and an empty value all pass', function() use ($entry, $iconField) {
    foreach (['solid:user', 'fa fa-thumbs-o-up', null] as $value) {
        $entry->clearErrors();
        $entry->setFieldValue('awesemoIcon', $value);
        $iconField->validateIcons($entry);

        if ($entry->hasErrors()) {
            return json_encode([$value, $entry->getErrors()]);
        }
    }

    return true;
});

check('an unchanged value is not re-checked, so a retired icon never blocks an unrelated save', function() use ($entry, $iconField) {
    $fresh = Entry::find()->id($entry->id)->status(null)->one();
    $fresh->title = 'Edited';
    $iconField->validateIcons($fresh);

    return !$fresh->hasErrors() ?: json_encode($fresh->getErrors());
});

check('an Icons field refuses more icons than its maximum', function() use ($entry, $iconsField) {
    $limited = clone $iconsField;
    $limited->maxIcons = 2;
    $entry->clearErrors();
    $entry->setFieldValue('awesemoIcons', ['solid:user', 'solid:star', 'brands:github']);
    $limited->validateIcons($entry);
    $tooMany = $entry->getErrors('awesemoIcons');

    $entry->clearErrors();
    $entry->setFieldValue('awesemoIcons', ['solid:user', 'solid:star']);
    $limited->validateIcons($entry);

    return $tooMany !== [] && !$entry->hasErrors() ?: json_encode([$tooMany, $entry->getErrors()]);
});

// -----------------------------------------------------------------------------
section('GraphQL — security');

check('render arguments are encoded, never spliced into markup', function() use ($run, $allowed, $iconOf) {
    $html = (string)($iconOf($run($allowed, 'awesemoIcon { html(mode: "webfont", class: "x\\" onmouseover=\\"alert(1)", label: "<script>") svg(title: "</title><script>") }')) ['html'] ?? '');
    $svg = (string)($iconOf($run($allowed, 'awesemoIcon { svg(title: "</title><script>alert(1)</script>") }'))['svg'] ?? '');

    return $html !== '' && !str_contains($html, 'onmouseover="') && !str_contains($html, '<script')
        && $svg !== '' && !str_contains($svg, '<script')
        ?: $html . ' | ' . $svg;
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
