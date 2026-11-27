<?php

declare(strict_types=1);

use CraftCms\Cms\Gql\Data\GqlSchema;
use CraftCms\Cms\Gql\Gql;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Str;
use JustinHoltWeb\Awesemo\Models\Icon;

beforeEach(fn () => awesemo());

/** @param  list<string>  $scope */
function gqlSchema(array $scope): GqlSchema
{
    // The primary site's scope, which entry lookups (mutations included) are filtered by. A fresh
    // uid every time: results are cached per schema uid + query.
    $site = 'sites.'.Sites::getPrimarySite()->uid.':read';

    return new GqlSchema(['name' => 'Awesemo test', 'scope' => [...$scope, $site], 'uid' => Str::uuid()->toString()]);
}

/**
 * Debug mode off, as on a production site: an error message a client sees is one Craft decided
 * is safe to show.
 *
 * @return array<string, mixed>
 */
function gql(GqlSchema $schema, string $query): array
{
    $gql = app(Gql::class);
    config(['app.debug' => false]);
    $gql->flushCaches();

    return $gql->executeQuery($schema, $query);
}

/** The save mutation for the fixture's entry type, found by introspection. */
function saveMutation(GqlSchema $schema): ?string
{
    $fields = gql($schema, '{ __schema { mutationType { fields { name } } } }')['data']['__schema']['mutationType']['fields'] ?? [];

    foreach ($fields as $field) {
        if (str_starts_with($field['name'], 'save_') && str_contains($field['name'], 'iconic') && str_ends_with($field['name'], '_Entry')) {
            return $field['name'];
        }
    }

    return null;
}

it('returns Icon and Icons fields as AwesemoIcon objects', function () {
    $fixture = iconFixture();
    iconEntry($fixture, ['myIcon' => ['name' => 'user', 'style' => 'regular', 'options' => ['size' => '2x']], 'myIcons' => ['fab fa-github', 'solid:star']]);
    $schema = gqlSchema(["sections.{$fixture['section']->uid}:read"]);

    $result = gql($schema, '{ entries(section: "iconic") { ... on iconic_Entry {
        myIcon { name style family key label classes unicode styles categories options viewBox paths svg html(mode: "webfont", size: "lg") }
        myIcons { key }
    } } }');
    $icon = $result['data']['entries'][0]['myIcon'] ?? null;

    expect($result['errors'] ?? null)->toBeNull()
        ->and($icon['key'])->toBe('regular:user')
        ->and($icon['classes'])->toBe('fa-regular fa-user')
        ->and($icon['unicode'])->toBe('f007')
        ->and($icon['styles'])->toContain('solid')
        ->and(json_decode($icon['options'], true))->toBe(['size' => '2x'])
        ->and($icon['paths'])->toHaveCount(1)
        ->and($icon['svg'])->toStartWith('<svg')
        ->and($icon['html'])->toContain('fa-lg')
        ->and(array_column($result['data']['entries'][0]['myIcons'], 'key'))->toBe(['brands:github', 'solid:star']);
});

it('never splices render arguments into markup', function () {
    $fixture = iconFixture();
    iconEntry($fixture, ['myIcon' => 'solid:user']);
    $schema = gqlSchema(["sections.{$fixture['section']->uid}:read"]);

    $result = gql($schema, '{ entries(section: "iconic") { ... on iconic_Entry { myIcon {
        html(mode: "webfont", class: "x\" onmouseover=\"alert(1)", label: "<script>")
        svg(title: "</title><script>alert(1)</script>")
    } } } }');
    $icon = $result['data']['entries'][0]['myIcon'];

    expect($icon['html'])->not->toContain('onmouseover="')->not->toContain('<script')
        ->and($icon['svg'])->not->toContain('<script');
});

it('has no catalogue queries without the awesemoIcons scope', function () {
    foreach (['awesemoIcon' => '{ awesemoIcon(icon: "user") { name } }', 'awesemoIcons' => '{ awesemoIcons { name } }', 'awesemoDelivery' => '{ awesemoDelivery { mode } }'] as $field => $query) {
        $result = gql(gqlSchema([]), $query);

        expect($result['data'][$field] ?? null)->toBeNull();
    }
});

it('looks icons up by any spelling, legacy names included', function () {
    $schema = gqlSchema(['awesemoIcons:read']);
    $result = gql($schema, '{ a: awesemoIcon(icon: "fa fa-thumbs-o-up") { key classes } b: awesemoIcon(icon: "not-an-icon-at-all") { key } }');

    expect($result['data']['a'])->toBe(['key' => 'regular:thumbs-up', 'classes' => 'fa-regular fa-thumbs-up'])
        ->and($result['data']['b'])->toBeNull();
});

it('searches, ranks and pages like the picker', function () {
    $schema = gqlSchema(['awesemoIcons:read']);
    $first = gql($schema, '{ awesemoIcons(search: "user", limit: 3) { name key html(mode: "svg") } }')['data']['awesemoIcons'];
    $second = gql($schema, '{ awesemoIcons(search: "user", limit: 3, offset: 3) { name } }')['data']['awesemoIcons'];
    $brands = gql($schema, '{ awesemoIcons(style: "brands", limit: 5) { style } }')['data']['awesemoIcons'];
    $tooMany = gql($schema, '{ awesemoIcons(limit: 500) { name } }');

    expect($first)->toHaveCount(3)
        ->and($first[0]['key'])->toBe('solid:user')
        ->and($first[0]['html'])->toStartWith('<svg')
        ->and(array_intersect(array_column($first, 'name'), array_column($second, 'name')))->toBe([])
        ->and(array_unique(array_column($brands, 'style')))->toBe(['brands'])
        ->and(json_encode($tooMany['errors'] ?? []))->toContain('limit');
});

it('says which Font Awesome to load', function () {
    $result = gql(gqlSchema(['awesemoIcons:read']), '{ awesemoDelivery { source version major mode cssUrls jsUrls } }');
    $source = awesemo()->sources->getSource();

    expect($result['data']['awesemoDelivery'])->toMatchArray([
        'source' => $source->type,
        'major' => $source->major,
        'cssUrls' => array_values($source->cssUrls),
        'mode' => awesemo()->getSettings()->mode,
    ]);
});

it('writes icons with mutations, resolving any spelling and keeping only presentational options', function () {
    $fixture = iconFixture();
    $entry = iconEntry($fixture, ['myIcon' => 'solid:user']);
    $schema = gqlSchema(["sections.{$fixture['section']->uid}:read", "sections.{$fixture['section']->uid}:save"]);
    $mutation = saveMutation($schema);

    expect($mutation)->not->toBeNull();

    $options = json_encode(json_encode(['size' => '2x', 'onmouseover' => 'alert(1)']));
    $result = gql($schema, "mutation { {$mutation}(id: {$entry->id}, myIcon: { name: \"fa fa-thumbs-o-up\" }, myIcons: [{ name: \"github\", style: \"brands\" }, { name: \"star\", options: {$options} }]) { id } }");
    $fresh = freshEntry($entry);

    expect(array_column($result['errors'] ?? [], 'message'))->toBe([])
        ->and($fresh->getFieldValue('myIcon')->getKey())->toBe('regular:thumbs-up')
        ->and(array_map(fn (Icon $i) => $i->getKey(), $fresh->getFieldValue('myIcons')))->toBe(['brands:github', 'solid:star'])
        ->and($fresh->getFieldValue('myIcons')[1]->forStorage()['options'])->toBe(['size' => '2x']);
});

it('refuses a mutation with an icon that does not exist, naming it', function () {
    $fixture = iconFixture();
    $entry = iconEntry($fixture, ['myIcon' => 'solid:user']);
    $schema = gqlSchema(["sections.{$fixture['section']->uid}:read", "sections.{$fixture['section']->uid}:save"]);
    $mutation = saveMutation($schema);

    $result = gql($schema, "mutation { {$mutation}(id: {$entry->id}, myIcon: { name: \"definitely-not-an-icon\" }) { id } }");

    expect(json_encode($result['errors'] ?? []))->toContain('definitely-not-an-icon')
        ->and(freshEntry($entry)->getFieldValue('myIcon')->getKey())->toBe('solid:user');
});
