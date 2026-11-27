<?php
/**
 * Awesemo integration checks.
 *
 * Run inside the plugin-testing container, from the site root:
 *
 *     docker exec -w /var/www/html ddev-plugin-testing-web php /var/www/craft-awesemo/tests/integration/checks.php
 *
 * Covers what a unit fixture cannot: a catalogue built from the real metadata, name resolution
 * through it, the render pipeline in all three modes, the sanitiser, and the duplicate stripper
 * against realistic markup.
 *
 * Idempotent and self-cleaning: every custom icon it creates is deleted on the way out, and the
 * plugin settings it changes are put back.
 */

$root = getcwd();
require $root . '/bootstrap.php';

/** @var craft\console\Application $app */
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';

use craft\helpers\Json;
use justinholtweb\awesemo\helpers\Names;
use justinholtweb\awesemo\models\CustomIcon;
use justinholtweb\awesemo\models\Icon;
use justinholtweb\awesemo\models\RenderOptions;
use justinholtweb\awesemo\models\Settings;
use justinholtweb\awesemo\Plugin;

$passed = 0;
$failed = 0;
$createdIcons = [];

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
$settings = $plugin->getSettings();
$originalSettings = $settings->toArray();
$suffix = substr(md5((string)microtime(true)), 0, 6);

// -----------------------------------------------------------------------------
section('Names — every spelling anyone writes');

$spellings = [
    'user' => ['classic', null, 'user'],
    'fa-user' => ['classic', null, 'user'],
    'fa fa-user' => ['classic', null, 'user'],
    'fas fa-user' => ['classic', 'solid', 'user'],
    'far fa-user' => ['classic', 'regular', 'user'],
    'fa-solid fa-user' => ['classic', 'solid', 'user'],
    'fa-regular fa-user' => ['classic', 'regular', 'user'],
    'fab fa-github' => ['brands', 'brands', 'github'],
    'fa-brands fa-github' => ['brands', 'brands', 'github'],
    'fa-sharp fa-regular fa-bell' => ['sharp', 'regular', 'bell'],
    'solid:user' => ['classic', 'solid', 'user'],
    'brands:github' => ['brands', 'brands', 'github'],
    'sharp-solid:bell' => ['sharp', 'solid', 'bell'],
    'fass fa-bell' => ['sharp', 'solid', 'bell'],
];

foreach ($spellings as $input => $expected) {
    check('“' . $input . '” parses', function() use ($input, $expected) {
        $parsed = Names::parse($input);
        $actual = [$parsed['family'] ?? 'classic', $parsed['style'], $parsed['name']];

        return $actual === $expected ?: 'got ' . Json::encode($actual) . ', wanted ' . Json::encode($expected);
    });
}

check('modifier classes are not mistaken for the name', function() {
    $parsed = Names::parse('fa-solid fa-fw fa-2x fa-spin fa-user');

    return $parsed['name'] === 'user' ?: "got {$parsed['name']}";
});

check('class spelling follows the major version', function() {
    $cases = [
        [4, 'classic', 'solid', ['fa']],
        [5, 'classic', 'solid', ['fas']],
        [5, 'brands', 'brands', ['fab']],
        [6, 'classic', 'solid', ['fa-solid']],
        [6, 'brands', 'brands', ['fa-brands']],
        [6, 'sharp', 'regular', ['fa-sharp', 'fa-regular']],
        [7, 'duotone', 'solid', ['fa-duotone', 'fa-solid']],
    ];

    foreach ($cases as [$major, $family, $style, $expected]) {
        $actual = Names::styleClasses($major, $family, $style);

        if ($actual !== $expected) {
            return "v$major $family/$style gave " . Json::encode($actual);
        }
    }

    return true;
});

// -----------------------------------------------------------------------------
section('The catalogue');

check('a catalogue is built for the current source', function() use ($plugin) {
    if (!$plugin->catalog->getIsBuilt()) {
        $plugin->catalog->build(null, true);
    }

    $info = $plugin->catalog->info();

    return $info['icons'] > 500 ?: 'only ' . $info['icons'] . ' icons';
});

check('the runtime index is small enough to read on a page view', function() use ($plugin) {
    $bytes = filesize($plugin->catalog->filePath('runtime'));

    // The whole design of three artifacts rests on this: the file every render touches must stay
    // an order of magnitude smaller than the path data.
    return $bytes < 250000 ?: "runtime index is $bytes bytes";
});

check('path data is separate, and big', function() use ($plugin) {
    $paths = $plugin->catalog->filePath('paths');

    return is_file($paths) && filesize($paths) > filesize($plugin->catalog->filePath('runtime')) * 4
        ?: 'path data is missing or not much bigger than the runtime index';
});

check('a range version resolves to a concrete release', function() use ($plugin) {
    $version = $plugin->catalog->info()['version'];

    return (bool)preg_match('/^\d+\.\d+\.\d+$/', $version) ?: 'version recorded as “' . $version . '”';
});

check('styles are read from metadata, not guessed', fn() => Plugin::getInstance()->catalog->getHasStyleData() ?: 'style data flagged as inferred');

check('the free set has solid, regular and brands', function() use ($plugin) {
    $styles = $plugin->catalog->styles();

    foreach (['solid', 'regular', 'brands'] as $style) {
        if (!in_array($style, $styles, true)) {
            return "missing $style — got " . implode(', ', $styles);
        }
    }

    return true;
});

check('user is solid and regular; github is brands only', function() use ($plugin) {
    $user = $plugin->catalog->stylesFor('user');
    $github = $plugin->catalog->stylesFor('github');

    return in_array('solid', $user, true) && in_array('regular', $user, true) && $github === ['brands']
        ?: 'user: ' . implode(',', $user) . ' github: ' . implode(',', $github);
});

check('categories are picked up from the metadata directory', function() use ($plugin) {
    // Categories live in `categories.yml` and in no other file, so this is the check that the
    // build looked somewhere the icon metadata never mentions.
    $categories = $plugin->catalog->categories();
    $user = $plugin->catalog->definition('user');

    return count($categories) > 20 && $user !== null && $user->categories !== []
        ?: count($categories) . ' categories, user has ' . Json::encode($user?->categories);
});

check('search ranks an exact name first', function() use ($plugin) {
    $results = $plugin->catalog->search('user', [], 5);

    return ($results['icons'][0]->name ?? '') === 'user' ?: 'got ' . ($results['icons'][0]->name ?? 'nothing');
});

check('search finds icons by Font Awesome’s own search terms', function() use ($plugin) {
    $results = $plugin->catalog->search('coffee', [], 10);
    $names = array_map(static fn($definition) => $definition->name, $results['icons']);

    return in_array('mug-saucer', $names, true) ?: 'got ' . implode(', ', $names);
});

check('a style filter excludes icons that do not have it', function() use ($plugin) {
    $results = $plugin->catalog->search('', ['style' => 'brands'], 50);

    foreach ($results['icons'] as $definition) {
        if (!$definition->hasStyle('brands')) {
            return $definition->name . ' is not a brand';
        }
    }

    return count($results['icons']) > 0 ?: 'no brands found at all';
});

check('CSS parsing is a working fallback', function() use ($plugin) {
    $css = '.fa-user:before{content:"\f007"}.fa-house::before,.fa-home::before{content:"\f015"}';
    $parsed = $plugin->catalog->parseCss($css, 'fixture.css');

    return isset($parsed['icons']['user'], $parsed['icons']['house'], $parsed['icons']['home'])
        && $parsed['icons']['user']->unicode === 'f007'
        ?: 'got ' . implode(', ', array_keys($parsed['icons']));
});

check('metadata parsing keeps free styles and drops Pro ones', function() use ($plugin) {
    $json = Json::encode([
        'widget' => [
            'label' => 'Widget',
            'unicode' => 'f000',
            'search' => ['terms' => ['gizmo']],
            'familyStylesByLicense' => [
                'free' => [['family' => 'classic', 'style' => 'solid']],
                'pro' => [['family' => 'classic', 'style' => 'thin'], ['family' => 'sharp', 'style' => 'solid']],
            ],
            'aliases' => ['names' => ['gadget']],
            'svgs' => ['classic' => ['solid' => ['width' => 512, 'height' => 512, 'path' => 'M0 0h512v512H0z']]],
        ],
    ]);

    $parsed = $plugin->catalog->parseMetadata($json, 'fixture.json');
    $widget = $parsed['icons']['widget'] ?? null;

    return $widget
        && $widget->styles === ['solid']
        && $widget->terms === ['gizmo']
        && ($parsed['aliases']['gadget'] ?? null) === 'widget'
        && isset($parsed['paths']['solid:widget'])
        ?: 'parsed as ' . Json::encode($widget);
});

check('a Pro-only style brings no path data with it', function() use ($plugin) {
    $json = Json::encode([
        'widget' => [
            'familyStylesByLicense' => ['free' => [['family' => 'classic', 'style' => 'solid']]],
            'svgs' => [
                'classic' => [
                    'solid' => ['width' => 512, 'height' => 512, 'path' => 'M0 0'],
                    'thin' => ['width' => 512, 'height' => 512, 'path' => 'M1 1'],
                ],
            ],
        ],
    ]);

    $parsed = $plugin->catalog->parseMetadata($json, 'fixture.json');

    return !isset($parsed['paths']['thin:widget']) ?: 'thin path data was kept';
});

// -----------------------------------------------------------------------------
section('Resolution');

check('a bare name takes the site default style', function() use ($plugin) {
    $icon = $plugin->icons->resolve('user');

    return $icon && $icon->style === 'solid' && $icon->name === 'user' ?: 'got ' . ($icon?->getKey() ?? 'null');
});

check('an explicit style is kept', function() use ($plugin) {
    $icon = $plugin->icons->resolve('fa-regular fa-user');

    return $icon?->getKey() === 'regular:user' ?: 'got ' . ($icon?->getKey() ?? 'null');
});

check('a style the icon does not have is downgraded, not left broken', function() use ($plugin) {
    // `github` is brands-only, so asking for it in regular has to give something renderable.
    $icon = $plugin->icons->resolve('fa-regular fa-github');

    return $icon?->getKey() === 'brands:github' ?: 'got ' . ($icon?->getKey() ?? 'null');
});

check('brands resolve to the brands family whichever way they are written', function() use ($plugin) {
    $keys = array_map(
        static fn($written) => Plugin::getInstance()->icons->resolve($written)?->getKey(),
        ['fab fa-github', 'fa-brands fa-github', 'brands:github', 'github'],
    );

    return count(array_unique($keys)) === 1 && $keys[0] === 'brands:github' ?: 'got ' . Json::encode($keys);
});

check('an alias resolves to the icon it was renamed to', function() use ($plugin) {
    // `coffee` became `mug-saucer` in v6 and is kept as an alias in the metadata.
    $icon = $plugin->icons->resolve('coffee');

    return $icon !== null && $icon->name !== 'coffee' ?: 'coffee resolved to ' . ($icon?->getKey() ?? 'null');
});

check('a v4 name resolves through the shim table', function() use ($plugin) {
    $icon = $plugin->icons->resolve('fa fa-thumbs-o-up');

    return $icon?->getKey() === 'regular:thumbs-up' ?: 'got ' . ($icon?->getKey() ?? 'null');
});

check('legacy resolution can be switched off', function() use ($plugin, $settings, $originalSettings) {
    $settings->resolveLegacyNames = false;
    $plugin->icons->resolve('reset-memo-' . uniqid());
    $icons = new justinholtweb\awesemo\services\Icons();
    $result = $icons->resolve('fa fa-thumbs-o-up');
    $settings->resolveLegacyNames = true;

    return $result === null ?: 'still resolved to ' . $result->getKey();
});

check('a name that does not exist resolves to nothing', function() use ($plugin) {
    return $plugin->icons->resolve('definitely-not-an-icon-' . uniqid()) === null ?: 'something came back';
});

check('a fallback icon is used when one is configured', function() use ($plugin, $settings, $originalSettings) {
    $settings->fallbackIcon = 'solid:circle-question';
    $icons = new justinholtweb\awesemo\services\Icons();
    $icon = $icons->resolve('still-not-an-icon-' . uniqid());
    $settings->fallbackIcon = '';

    return $icon?->getKey() === 'solid:circle-question' ?: 'got ' . ($icon?->getKey() ?? 'null');
});

check('a mistyped fallback cannot recurse', function() use ($plugin, $settings, $originalSettings) {
    $settings->fallbackIcon = 'not-an-icon-either-' . uniqid();
    $icons = new justinholtweb\awesemo\services\Icons();
    $icon = $icons->resolve('nor-is-this-' . uniqid());
    $settings->fallbackIcon = '';

    return $icon === null ?: 'got ' . $icon->getKey();
});

check('exists() answers without a fallback confusing it', function() use ($plugin) {
    return $plugin->icons->exists('user') && !$plugin->icons->exists('nope-' . uniqid()) ?: 'wrong answer';
});

// -----------------------------------------------------------------------------
section('Rendering — web font');

check('the default render is an aria-hidden <i> with the right classes', function() use ($plugin) {
    $html = $plugin->icons->render('user')->__toString();

    return str_contains($html, '<i class="fa-solid fa-user')
        && str_contains($html, 'aria-hidden="true"')
        && str_contains($html, 'data-awesemo="solid:user"')
        ?: $html;
});

check('a label makes it an image with a name, not a hidden decoration', function() use ($plugin) {
    $html = (string)$plugin->icons->render('user', ['label' => 'Your account']);

    return str_contains($html, 'role="img"')
        && str_contains($html, 'aria-label="Your account"')
        && !str_contains($html, 'aria-hidden')
        ?: $html;
});

check('modifiers become the classes Font Awesome defines', function() use ($plugin) {
    $html = (string)$plugin->icons->render('user', [
        'size' => '2x',
        'fixedWidth' => true,
        'border' => true,
        'pull' => 'left',
        'flip' => 'horizontal',
        'rotate' => 90,
        'animation' => 'spin',
        'class' => 'text-red',
    ]);

    foreach (['fa-2x', 'fa-fw', 'fa-border', 'fa-pull-left', 'fa-flip-horizontal', 'fa-rotate-90', 'fa-spin', 'text-red'] as $class) {
        if (!str_contains($html, $class)) {
            return "no $class in $html";
        }
    }

    return true;
});

check('an arbitrary rotation goes through the custom property, not a class', function() use ($plugin) {
    $html = (string)$plugin->icons->render('user', ['rotate' => '37']);

    // Craft normalises inline styles on the way out, so match the declaration rather than the
    // exact spacing it decides on.
    return str_contains($html, 'fa-rotate-by') && preg_match('/--fa-rotate-angle:\s*37deg/', $html) ?: $html;
});

check('unknown options become attributes rather than vanishing', function() use ($plugin) {
    $html = (string)$plugin->icons->render('user', ['data-test' => 'yes', 'id' => 'my-icon']);

    return str_contains($html, 'data-test="yes"') && str_contains($html, 'id="my-icon"') ?: $html;
});

check('colour is applied inline', function() use ($plugin) {
    $html = (string)$plugin->icons->render('user', ['color' => '#c00']);

    return (bool)preg_match('/style="[^"]*color:\s*#c00/', $html) ?: $html;
});

check('a title is a tooltip, not an accessible name', function() use ($plugin) {
    $html = (string)$plugin->icons->render('user', ['title' => 'Account']);

    return str_contains($html, 'title="Account"') && str_contains($html, 'aria-hidden="true"') ?: $html;
});

check('render options survive a round trip through storage', function() {
    $icon = Icon::fromValue(['name' => 'user', 'style' => 'regular', 'options' => ['size' => 'lg', 'fixedWidth' => true]]);
    $stored = $icon->forStorage();
    $again = Icon::fromValue($stored);

    return $again?->options?->size === 'lg' && $again->options->fixedWidth === true && $again->style === 'regular'
        ?: Json::encode($stored);
});

check('class names follow a version change', function() use ($plugin, $settings, $originalSettings) {
    $settings->version = '5.15.4';
    $plugin->sources->getSource(true);
    $classes = (new Icon(name: 'user', style: 'solid'))->getClasses();

    $settings->version = $originalSettings['version'];
    $plugin->sources->getSource(true);

    return $classes === ['fas', 'fa-user'] ?: 'got ' . Json::encode($classes);
});

// -----------------------------------------------------------------------------
section('Rendering — inline SVG and sprites');

check('SVG mode renders a real path, not a font glyph', function() use ($plugin) {
    $html = (string)$plugin->icons->render('user', ['mode' => 'svg']);

    return str_starts_with($html, '<svg')
        && str_contains($html, 'viewBox="0 0 ')
        && str_contains($html, '<path fill="currentColor" d="M')
        && str_contains($html, 'focusable="false"')
        ?: $html;
});

check('an SVG icon keeps its Font Awesome classes so existing CSS still applies', function() use ($plugin) {
    $html = (string)$plugin->icons->render('user', ['mode' => 'svg', 'size' => 'lg']);

    return str_contains($html, 'awesemo-icon') && str_contains($html, 'fa-solid') && str_contains($html, 'fa-lg') ?: $html;
});

check('a title inside an SVG is a <title> element, not an attribute', function() use ($plugin) {
    $html = (string)$plugin->icons->render('user', ['mode' => 'svg', 'title' => 'Account']);

    return str_contains($html, '<title>Account</title>') && !str_contains($html, 'title="Account"') ?: $html;
});

check('rendering as SVG populates the subset', function() use ($plugin) {
    $plugin->svg->forgetSubset();
    (string)$plugin->icons->render('star', ['mode' => 'svg']);
    $subset = Json::decodeIfJson((string)file_get_contents($plugin->catalog->filePath('subset')));

    return isset($subset['solid:star']) ?: 'subset holds ' . implode(', ', array_keys((array)$subset));
});

check('the subset stays a fraction of the full path data', function() use ($plugin) {
    $subset = $plugin->catalog->filePath('subset');
    $paths = $plugin->catalog->filePath('paths');

    return is_file($subset) && filesize($subset) < filesize($paths) / 10
        ?: 'subset is ' . filesize($subset) . ' vs ' . filesize($paths);
});

check('sprite mode points at a symbol in the sprite', function() use ($plugin) {
    $html = (string)$plugin->icons->render('user', ['mode' => 'sprite']);

    return str_contains($html, '<use href="') && str_contains($html, '#solid-user') && !str_contains($html, 'viewBox')
        ?: $html;
});

check('a sprite builds and holds the icons it was given', function() use ($plugin) {
    $result = $plugin->svg->buildSprite(['solid:user', 'brands:github']);
    $svg = $plugin->svg->readSprite();

    return $result['icons'] === 2
        && str_contains((string)$svg, 'id="solid-user"')
        && str_contains((string)$svg, 'id="brands-github"')
        ?: Json::encode($result);
});

check('an icon with no path data falls back to the web font rather than nothing', function() use ($plugin) {
    $icon = new Icon(name: 'user', style: 'thin');
    $html = $plugin->renderer->html($icon, ['mode' => 'svg']);

    return str_starts_with($html, '<i class=') ?: $html;
});

// -----------------------------------------------------------------------------
section('Rich text');

check('web-font markup in rich text upgrades to SVG', function() use ($plugin) {
    $html = '<p>Hello <i class="fa-solid fa-user" data-awesemo="solid:user"></i> world</p>';
    $upgraded = $plugin->renderer->upgradeHtml($html, ['mode' => 'svg']);

    return str_contains($upgraded, '<svg') && str_contains($upgraded, '<p>Hello ') && str_contains($upgraded, ' world</p>')
        ?: $upgraded;
});

check('an author’s own classes survive the upgrade', function() use ($plugin) {
    $html = '<i class="fa-solid fa-user fa-2x my-brand"></i>';
    $upgraded = $plugin->renderer->upgradeHtml($html, ['mode' => 'svg']);

    return str_contains($upgraded, 'my-brand') && str_contains($upgraded, 'fa-2x') ?: $upgraded;
});

check('Redactor’s <em> rewrite still upgrades', function() use ($plugin) {
    // Redactor turns every `<i>` into an `<em>`, so a site that has been running one for years
    // has icons in all three elements and the upgrade has to know about it.
    $html = '<p><em class="fa-brands fa-apple"></em></p>';
    $upgraded = $plugin->renderer->upgradeHtml($html, ['mode' => 'svg']);

    return str_contains($upgraded, '<svg') && str_contains($upgraded, 'fa-apple') ?: $upgraded;
});

check('a span-form icon upgrades too', function() use ($plugin) {
    $html = '<span class="fa-solid fa-star" data-awesemo="solid:star" aria-hidden="true"></span>';
    $upgraded = $plugin->renderer->upgradeHtml($html, ['mode' => 'svg']);

    return str_starts_with($upgraded, '<svg') ?: $upgraded;
});

check('markup that is not an icon is left alone', function() use ($plugin) {
    $html = '<p><em>fa-not-a-thing</em> and <span class="fake">text</span></p>';

    return $plugin->renderer->upgradeHtml($html, ['mode' => 'svg']) === $html ?: 'it was changed';
});

check('an icon with content is not eaten', function() use ($plugin) {
    $html = '<i class="fa-solid fa-user">text inside</i>';

    return $plugin->renderer->upgradeHtml($html, ['mode' => 'svg']) === $html ?: 'it was changed';
});

// -----------------------------------------------------------------------------
section('Delivery and duplicates');

check('the source resolves to a real stylesheet URL', function() use ($plugin) {
    $source = $plugin->sources->getSource(true);

    return count($source->cssUrls) === 1 && str_contains($source->cssUrls[0], 'fontawesome-free@6.') ?: Json::encode($source->cssUrls);
});

check('a stylesheet subset always includes the base stylesheet', function() use ($plugin, $settings, $originalSettings) {
    $settings->cssFiles = ['solid', 'brands'];
    $source = $plugin->sources->forSettings($settings);
    $settings->cssFiles = ['all'];

    $files = array_map(static fn($url) => basename($url), $source->cssUrls);

    return $files[0] === 'fontawesome.min.css' && count($files) === 3 ?: Json::encode($files);
});

check('a kit is a script, not a stylesheet', function() use ($plugin, $settings, $originalSettings) {
    $settings->source = Settings::SOURCE_KIT;
    $settings->kitCode = 'abc123def4';
    $source = $plugin->sources->forSettings($settings);
    $settings->source = $originalSettings['source'];
    $settings->kitCode = '';

    return $source->cssUrls === []
        && $source->jsUrls === ['https://kit.fontawesome.com/abc123def4.js']
        ?: Json::encode($source->toArray());
});

check('cdnjs with a range falls back rather than serving a 404', function() use ($plugin, $settings, $originalSettings) {
    $settings->cdnProvider = 'cdnjs';
    $settings->version = '7';
    $source = $plugin->sources->forSettings($settings);
    $settings->cdnProvider = $originalSettings['cdnProvider'];
    $settings->version = $originalSettings['version'];

    return str_contains($source->cssUrls[0] ?? '', 'jsdelivr') && $source->notes !== [] ?: Json::encode($source->cssUrls);
});

check('“none” delivers nothing but still knows where the icons are', function() use ($plugin, $settings, $originalSettings) {
    $settings->source = Settings::SOURCE_NONE;
    $source = $plugin->sources->forSettings($settings);
    $settings->source = $originalSettings['source'];

    return $source->cssUrls === [] && $source->metadataUrls !== [] && !$source->getIsDelivering()
        ?: Json::encode($source->toArray());
});

check('the control panel gets a stylesheet even when the site does not', function() use ($plugin, $settings, $originalSettings) {
    $settings->source = Settings::SOURCE_NONE;
    $source = $plugin->sources->forSettings($settings);
    $settings->source = $originalSettings['source'];

    return count($source->getCpCssUrls()) === 1 && str_contains($source->getCpCssUrls()[0], '.min.css') ?: 'no CP stylesheet';
});

check('another copy of Font Awesome is stripped', function() use ($plugin) {
    $html = '<head><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">'
        . '<link rel="stylesheet" href="/assets/site.css"></head>';
    $result = $plugin->delivery->dedupe($html);

    return !str_contains($result, 'font-awesome/5.15.4') && str_contains($result, '/assets/site.css') ?: $result;
});

check('our own stylesheet is never stripped', function() use ($plugin) {
    $url = $plugin->sources->getSource(true)->cssUrls[0];
    $html = '<link rel="stylesheet" href="' . $url . '">';

    return $plugin->delivery->dedupe($html) === $html ?: 'it removed its own stylesheet';
});

check('a foreign kit script is stripped too', function() use ($plugin) {
    $html = '<script src="https://kit.fontawesome.com/somebodyelse.js" crossorigin="anonymous"></script><script src="/app.js"></script>';
    $result = $plugin->delivery->dedupe($html);

    return !str_contains($result, 'somebodyelse') && str_contains($result, '/app.js') ?: $result;
});

check('a preload link for a foreign copy goes as well', function() use ($plugin) {
    $html = '<link rel="preload" as="style" href="https://use.fontawesome.com/releases/v5.0.13/css/all.css">';

    return $plugin->delivery->dedupe($html) === '' ?: 'preload survived';
});

check('countForeign counts without changing anything', function() use ($plugin) {
    $html = '<link rel="stylesheet" href="https://example.com/font-awesome.css"><link rel="stylesheet" href="/site.css">';

    return $plugin->delivery->countForeign($html) === 1 ?: 'counted ' . $plugin->delivery->countForeign($html);
});

check('head() produces tags a template can print', function() use ($plugin) {
    $html = (string)$plugin->delivery->headHtml();

    return str_contains($html, 'rel="stylesheet"')
        && str_contains($html, 'fontawesome-free@')
        && str_contains($html, 'rel="preconnect"')
        ?: $html;
});

// -----------------------------------------------------------------------------
section('Custom icons');

$customName = 'awesemo-test-' . $suffix;

check('an SVG is sanitised on the way in', function() use ($plugin) {
    $svg = '<svg viewBox="0 0 24 24" onload="alert(1)"><script>alert(2)</script><path fill="#f00" d="M1 1h2v2H1z"/><a href="https://evil.test"><circle cx="5" cy="5" r="2"/></a></svg>';
    $parsed = $plugin->customIcons->parseSvg($svg);

    return !str_contains($parsed['body'], 'script')
        && !str_contains($parsed['body'], 'onload')
        && !str_contains($parsed['body'], 'evil.test')
        && str_contains($parsed['body'], '<path')
        ?: $parsed['body'];
});

check('a hard-coded fill is removed so the icon inherits colour', function() use ($plugin) {
    $parsed = $plugin->customIcons->parseSvg('<svg viewBox="0 0 10 10"><path fill="#ff0000" d="M0 0h10v10H0z"/></svg>');

    return !str_contains($parsed['body'], '#ff0000') ?: $parsed['body'];
});

check('the viewBox is read off the document', function() use ($plugin) {
    $parsed = $plugin->customIcons->parseSvg('<svg viewBox="0 0 640 480"><path d="M0 0h1v1H0z"/></svg>');

    return $parsed['width'] === 640 && $parsed['height'] === 480 ?: Json::encode($parsed);
});

check('width and height stand in for a missing viewBox', function() use ($plugin) {
    $parsed = $plugin->customIcons->parseSvg('<svg width="32" height="16"><path d="M0 0h1v1H0z"/></svg>');

    return $parsed['width'] === 32 && $parsed['height'] === 16 ?: Json::encode($parsed);
});

check('something that is not an SVG is refused', function() use ($plugin) {
    try {
        $plugin->customIcons->parseSvg('<p>hello</p>');
    } catch (Throwable $e) {
        return true;
    }

    return 'it was accepted';
});

check('a custom icon saves and is findable', function() use ($plugin, $customName, &$createdIcons) {
    $icon = new CustomIcon();
    $icon->setName($customName);
    $icon->label = 'Test Mark';
    $icon->setKeywords('logo, mark');
    $parsed = $plugin->customIcons->parseSvg('<svg viewBox="0 0 100 100"><path d="M10 10h80v80H10z"/></svg>');
    $icon->width = $parsed['width'];
    $icon->height = $parsed['height'];
    $icon->body = $parsed['body'];

    if (!$plugin->customIcons->save($icon)) {
        return Json::encode($icon->getErrors());
    }

    $createdIcons[] = $icon->id;

    return $plugin->customIcons->find($customName) !== null ?: 'saved but not found';
});

check('a custom icon renders as SVG even in web-font mode', function() use ($plugin, $customName) {
    $html = (string)$plugin->icons->render('custom:' . $customName, ['mode' => 'webfont']);

    return str_starts_with($html, '<svg') && str_contains($html, 'M10 10h80v80H10z') ?: $html;
});

check('a custom icon is searchable beside Font Awesome’s', function() use ($plugin, $customName) {
    $results = $plugin->icons->search($customName);
    $names = array_map(static fn($definition) => $definition->name, $results['icons']);

    return in_array($customName, $names, true) ?: 'got ' . implode(', ', $names);
});

check('an upload cannot shadow a Font Awesome icon of the same name', function() use ($plugin, &$createdIcons) {
    $icon = new CustomIcon();
    $icon->setName('user');
    $parsed = $plugin->customIcons->parseSvg('<svg viewBox="0 0 10 10"><path d="M0 0h10v10H0z"/></svg>');
    $icon->width = $parsed['width'];
    $icon->height = $parsed['height'];
    $icon->body = $parsed['body'];
    $plugin->customIcons->save($icon);
    $createdIcons[] = $icon->id;

    $resolved = Plugin::getInstance()->icons->resolve('user');
    $explicit = Plugin::getInstance()->icons->resolve('custom:user');

    return $resolved?->getKey() === 'solid:user' && $explicit?->getKey() === 'custom:user'
        ?: 'bare: ' . ($resolved?->getKey() ?? 'null') . ' explicit: ' . ($explicit?->getKey() ?? 'null');
});

check('two custom icons cannot share a name', function() use ($plugin, $customName) {
    $icon = new CustomIcon();
    $icon->setName($customName);
    $icon->body = '<path d="M0 0h1v1H0z"/>';

    return !$plugin->customIcons->save($icon) ?: 'a duplicate name was accepted';
});

// -----------------------------------------------------------------------------
section('Usage');

check('class markup in a template is found', function() use ($plugin) {
    $found = $plugin->usage->namesIn('<i class="fa-solid fa-user"></i> and <i class="fab fa-github"></i>');

    return isset($found['fa-solid fa-user'], $found['fab fa-github']) ?: 'got ' . Json::encode($found);
});

check('a Twig call is found', function() use ($plugin) {
    $found = $plugin->usage->namesIn("{{ awesemo('brands:github') }} {{ 'user'|awesemo }}");

    return isset($found['brands:github'], $found['user']) ?: 'got ' . Json::encode($found);
});

check('a stored field value is found, even escaped inside other JSON', function() use ($plugin) {
    $found = $plugin->usage->namesIn('{"someField":"{\"name\":\"star\",\"style\":\"solid\",\"family\":\"classic\"}"}');

    return isset($found['solid:star']) ?: 'got ' . Json::encode($found);
});

check('a scan writes a cache the sprite builder can read', function() use ($plugin) {
    $result = $plugin->usage->scan();

    return is_array($result['icons']) && is_array($plugin->usage->cachedKeys()) ?: 'no usable scan result';
});

// -----------------------------------------------------------------------------
section('Fields');

check('the Icon field stores JSON and hands back an Icon', function() {
    $field = new justinholtweb\awesemo\fields\IconField();
    $field->handle = 'testIcon';
    $serialized = $field->serializeValue(Icon::fromValue('fa-regular fa-user'));
    $normalized = $field->normalizeValue($serialized);

    return $normalized instanceof Icon && $normalized->getKey() === 'regular:user' && str_contains((string)$serialized, '"style":"regular"')
        ?: var_export($serialized, true);
});

check('an empty Icon field value is empty, not an icon called nothing', function() {
    $field = new justinholtweb\awesemo\fields\IconField();

    return $field->normalizeValue('') === null && $field->serializeValue(null) === null ?: 'empty was not empty';
});

check('the Icons field keeps order', function() {
    $field = new justinholtweb\awesemo\fields\IconsField();
    $serialized = $field->serializeValue([Icon::fromValue('brands:github'), Icon::fromValue('solid:user')]);
    $icons = $field->normalizeValue($serialized);

    return count($icons) === 2 && $icons[0]->getKey() === 'brands:github' && $icons[1]->getKey() === 'solid:user'
        ?: var_export($serialized, true);
});

check('search keywords include the icon’s own search terms', function() {
    $field = new justinholtweb\awesemo\fields\IconField();
    $element = new craft\elements\Entry();
    $keywords = $field->getSearchKeywords(Icon::fromValue('solid:user'), $element);

    return str_contains($keywords, 'user') && strlen($keywords) > 10 ?: 'got “' . $keywords . '”';
});

// -----------------------------------------------------------------------------
section('Templates');

check('the Twig function renders', function() {
    $rendered = Craft::$app->getView()->renderString("{{ awesemo('solid:user') }}");

    return str_contains($rendered, 'fa-solid fa-user') ?: $rendered;
});

check('the filter renders, with options', function() {
    $rendered = Craft::$app->getView()->renderString("{{ 'brands:github'|awesemo({ size: 'lg' }) }}");

    return str_contains($rendered, 'fa-brands fa-github') && str_contains($rendered, 'fa-lg') ?: $rendered;
});

check('an unknown name costs an icon, not the page', function() {
    $rendered = Craft::$app->getView()->renderString("before{{ awesemo('nope-nope-nope') }}after");

    return trim($rendered) === 'beforeafter' ?: $rendered;
});

check('craft.awesemo answers the questions a template asks', function() {
    $rendered = Craft::$app->getView()->renderString(
        "{{ craft.awesemo.version() }}|{{ craft.awesemo.exists('user') ? 'y' : 'n' }}|{{ craft.awesemo.icon('user').label }}"
    );

    return (bool)preg_match('/^\d+\.\d+\.\d+\|y\|User$/', trim($rendered)) ?: $rendered;
});

check('the rich-text filter is reachable from Twig', function() {
    $rendered = Craft::$app->getView()->renderString(
        "{{ '<i class=\"fa-solid fa-user\"></i>'|awesemoIcons({ mode: 'svg' }) }}"
    );

    return str_contains($rendered, '<svg') ?: $rendered;
});

// -----------------------------------------------------------------------------
section('Health');

check('health reports a clean bill when nothing is wrong', function() use ($plugin) {
    $issues = $plugin->health->check();
    $keys = array_map(static fn($issue) => $issue->key, $issues);

    return !in_array('catalog-missing', $keys, true) && !in_array('source-unreachable', $keys, true)
        ?: 'got ' . implode(', ', $keys);
});

check('a stylesheet subset that misses a used style is an error', function() use ($plugin, $settings, $originalSettings) {
    $settings->cssFiles = ['solid'];
    $settings->mode = Settings::MODE_WEBFONT;

    // A brands icon is in use — that is exactly the case the check exists for.
    $usage = ['icons' => ['brands:github' => ['style' => 'brands', 'known' => true]], 'unknown' => []];
    $reflection = new ReflectionMethod($plugin->health, 'checkSubsetCoverage');
    $reflection->setAccessible(true);
    $issue = $reflection->invoke($plugin->health, $usage);

    $settings->cssFiles = $originalSettings['cssFiles'];
    $settings->mode = $originalSettings['mode'];

    return $issue->level === 'error' && $issue->items === ['brands'] ?: Json::encode($issue->toArray());
});

check('delivery off with web-font icons is a warning', function() use ($plugin, $settings, $originalSettings) {
    $settings->delivery = Settings::DELIVERY_OFF;
    $settings->mode = Settings::MODE_WEBFONT;
    $keys = array_map(static fn($issue) => $issue->key, $plugin->health->check());
    $settings->delivery = $originalSettings['delivery'];
    $settings->mode = $originalSettings['mode'];

    return in_array('delivery-off', $keys, true) ?: 'got ' . implode(', ', $keys);
});

check('every issue says what to do about it', function() use ($plugin) {
    foreach ($plugin->health->check() as $issue) {
        if ($issue->getIsProblem() && $issue->fix === '' && $issue->actionUrl === null) {
            return $issue->key . ' has no fix and no action';
        }
    }

    return true;
});

// -----------------------------------------------------------------------------
section('A new container — storage/ gone, the database still there (issue #1)');

$dropLocal = function(array $names) use ($plugin): void {
    foreach ($names as $name) {
        @unlink($plugin->artifacts->path($name));
    }

    $plugin->catalog->forget();
};

check('a build keeps every artifact in the database too', function() use ($plugin) {
    $plugin->catalog->build(null, true);

    foreach (['runtime', 'catalog', 'paths'] as $kind) {
        $name = $plugin->catalog->fileName($kind);
        $stored = (new craft\db\Query())->from('{{%awesemo_artifacts}}')->where(['name' => $name])->exists();

        if (!$stored) {
            return "$name has no row";
        }
    }

    return true;
});

check('the catalogue comes back with no rebuild and the same build time', function() use ($plugin, $dropLocal) {
    $before = $plugin->catalog->info();
    $dropLocal(array_map(fn($kind) => $plugin->catalog->fileName($kind), ['runtime', 'catalog', 'paths']));

    if (is_file($plugin->catalog->filePath('runtime'))) {
        return 'the local file was not removed';
    }

    $after = $plugin->catalog->info();

    return $after['built']
        && $after['icons'] === $before['icons']
        && $after['searchable'] === $before['searchable']
        && abs((int)$after['builtAt'] - (int)$before['builtAt']) <= 2
        ?: Json::encode(['before' => $before, 'after' => $after]);
});

check('the picker search works straight after a restore', function() use ($plugin, $dropLocal) {
    $dropLocal([$plugin->catalog->fileName('runtime'), $plugin->catalog->fileName('catalog')]);
    $results = $plugin->catalog->search('user');

    return $results['total'] > 0 && $results['icons'][0]->name === 'user' ?: 'total ' . $results['total'];
});

check('shims resolve on a new container, not just plain names', function() use ($plugin, $dropLocal) {
    $dropLocal([$plugin->catalog->fileName('runtime')]);
    $icon = $plugin->icons->resolve('fa fa-thumbs-o-up', false);

    return $icon !== null && $icon->name === 'thumbs-up' ?: 'resolved to ' . ($icon?->getKey() ?? 'nothing');
});

check('SVG path data comes back too', function() use ($plugin, $dropLocal) {
    $dropLocal([$plugin->catalog->fileName('paths')]);

    return $plugin->svg->getHasPathData() ?: 'no path data after restore';
});

check('the sprite survives, with the same cache-buster on every server', function() use ($plugin, $dropLocal) {
    $plugin->svg->buildSprite(['solid:user']);
    $built = filemtime($plugin->svg->spritePath());
    $dropLocal([$plugin->svg->spriteName()]);

    return str_contains((string)$plugin->svg->readSprite(), 'id="solid-user"')
        && abs(filemtime($plugin->svg->spritePath()) - $built) <= 2
        ?: 'sprite missing, or restored with a different time than it was built with';
});

check('the usage scan survives', function() use ($plugin, $dropLocal) {
    $plugin->usage->scan();
    $dropLocal(['usage.json']);

    return is_array($plugin->usage->cached()) ?: 'usage scan lost';
});

check('with nothing anywhere, the picker builds the catalogue itself', function() use ($plugin) {
    $plugin->catalog->clear();
    Craft::$app->getCache()->delete('awesemo:build:' . $plugin->sources->getSource()->getKey() . ':failed');

    if ($plugin->catalog->getIsBuilt()) {
        return 'clear() left a catalogue behind';
    }

    return $plugin->catalog->ensureBuilt() && $plugin->catalog->info()['icons'] > 500
        ?: 'ensureBuilt did not produce a catalogue';
});

// -----------------------------------------------------------------------------
section('Stored options are content, not code');

check('a stored value cannot carry attributes, an element name, an id or free-form CSS', function() {
    $icon = Icon::fromValue(Json::encode(['name' => 'user', 'style' => 'solid', 'options' => [
        'onmouseover' => 'alert(1)',
        'attributes' => ['onclick' => 'alert(2)'],
        'tag' => 'img src=x onerror=alert(3)',
        'id' => 'x" onfocus="alert(4)',
        'color' => 'red;background:url(javascript:alert(5))',
        'rotate' => '90deg;background:url(x)',
        'class' => 'ok" onblur="alert(6)',
        'size' => '2x',
        'fixedWidth' => true,
    ]]));
    $html = (string)$icon->render(['mode' => Settings::MODE_WEBFONT]);

    foreach (['onmouseover', 'onclick', 'onerror', 'onfocus', 'onblur', 'javascript', '<img', 'background'] as $bad) {
        if (str_contains($html, $bad)) {
            return "$bad survived: $html";
        }
    }

    return str_contains($html, 'fa-2x') && str_contains($html, 'fa-fw') && str_starts_with($html, '<i ') ?: $html;
});

check('presentational stored options still work', function() {
    $stored = justinholtweb\awesemo\models\RenderOptions::sanitizeStored([
        'size' => 'lg', 'animation' => 'spin', 'rotate' => 90, 'flip' => 'both', 'pull' => 'left',
        'label' => 'Account', 'color' => '#c00', 'class' => 'one two', 'border' => 1, 'nonsense' => 'x',
    ]);

    return $stored === [
        'size' => 'lg', 'animation' => 'spin', 'rotate' => '90', 'flip' => 'both', 'pull' => 'left',
        'label' => 'Account', 'color' => '#c00', 'class' => ['one', 'two'], 'border' => true,
    ] ?: json_encode($stored);
});

check('template options keep data attributes, but never an event handler or a broken name', function() {
    $html = (string)Plugin::getInstance()->icons->render('solid:user', [
        'mode' => Settings::MODE_WEBFONT,
        'data-track' => 'nav',
        'onclick' => 'alert(1)',
        'x" onmouseover="alert(2)' => 'y',
    ]);

    return str_contains($html, 'data-track="nav"') && !str_contains($html, 'onclick') && !str_contains($html, 'onmouseover') ?: $html;
});

// -----------------------------------------------------------------------------
section('Control panel sidebar');

check('blank sidebar settings are stored as null and change nothing', function() use ($plugin) {
    $nav = new Settings(['navLabel' => '  ', 'navIcon' => '', 'navIconSvg' => "\n"]);
    $nav->validate(['navLabel', 'navIcon', 'navIconSvg']);
    $item = $plugin->customiseNavItem(['label' => 'Awesemo', 'icon' => '/default.svg'], $nav);

    return $nav->navLabel === null && $nav->navIcon === null && $nav->navIconSvg === null
        && $item === ['label' => 'Awesemo', 'icon' => '/default.svg']
        ?: json_encode([$nav->toArray(['navLabel', 'navIcon', 'navIconSvg']), $item]);
});

check('a label and a Craft icon name replace the defaults', function() use ($plugin) {
    $nav = new Settings(['navLabel' => 'Icons', 'navIcon' => 'icons']);
    $item = $plugin->customiseNavItem(['label' => 'Awesemo', 'icon' => '/default.svg'], $nav);

    return $nav->validate(['navLabel', 'navIcon']) && $item === ['label' => 'Icons', 'icon' => 'icons'] ?: json_encode([$nav->getErrors(), $item]);
});

check('an icon name Craft does not have is refused, and never reaches the nav', function() use ($plugin) {
    $nav = new Settings(['navIcon' => 'no-such-icon-anywhere']);
    $item = $plugin->customiseNavItem(['label' => 'Awesemo', 'icon' => '/default.svg'], $nav);

    return !$nav->validate(['navIcon']) && $item['icon'] === '/default.svg' ?: json_encode($item);
});

check('pasted SVG wins over the icon name, and is sanitised every time it is drawn', function() use ($plugin) {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><script>alert(1)</script><circle cx="5" cy="5" r="4" onload="alert(2)"/></svg>';
    $nav = new Settings(['navIcon' => 'icons', 'navIconSvg' => $svg]);
    $item = $plugin->customiseNavItem(['label' => 'Awesemo', 'icon' => '/default.svg'], $nav);
    $icon = (string)$item['icon'];

    return $nav->validate(['navIcon', 'navIconSvg']) && str_starts_with($icon, '<svg') && str_contains($icon, '<circle')
        && !str_contains($icon, '<script') && !str_contains($icon, 'onload')
        ?: $icon;
});

check('text that is not one <svg> element is refused, and a path is never read as a file', function() use ($plugin) {
    foreach (['/etc/passwd', '<div>no</div>', '<svg><g></svg>', '<svg></svg><svg></svg>'] as $bad) {
        $nav = new Settings(['navIconSvg' => $bad]);
        $item = $plugin->customiseNavItem(['label' => 'Awesemo', 'icon' => '/default.svg'], $nav);

        if ($nav->validate(['navIconSvg']) || $item['icon'] !== '/default.svg') {
            return 'accepted: ' . $bad;
        }
    }

    return true;
});

check('the real nav item carries the settings through', function() use ($plugin, $settings) {
    $before = [$settings->navLabel, $settings->navIcon];
    $settings->navLabel = 'Font Awesome';
    $settings->navIcon = 'icons';

    try {
        $item = $plugin->getCpNavItem();
    } finally {
        [$settings->navLabel, $settings->navIcon] = $before;
    }

    return ($item['label'] ?? null) === 'Font Awesome' && ($item['icon'] ?? null) === 'icons' && isset($item['subnav']['icons'])
        ?: json_encode($item);
});

// -----------------------------------------------------------------------------
section('Cleanup');

foreach ($createdIcons as $id) {
    $plugin->customIcons->delete($id);
}

check('every custom icon this run created is gone', function() use ($plugin, $customName) {
    return $plugin->customIcons->find($customName) === null && $plugin->customIcons->find('user') === null
        ?: 'a test icon survived';
});

$plugin->getSettings()->setAttributes($originalSettings, false);
$plugin->sources->getSource(true);

echo "\n";
echo $failed === 0
    ? "All $passed checks passed.\n"
    : "$passed passed, $failed FAILED.\n";

exit($failed === 0 ? 0 : 1);
