<?php

declare(strict_types=1);

use CraftCms\Cms\Database\Table;
use CraftCms\Cms\ProjectConfig\ProjectConfig;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use JustinHoltWeb\Awesemo\Fields\IconField;
use JustinHoltWeb\Awesemo\Fields\IconsField;
use JustinHoltWeb\Awesemo\Helpers\LegacyClassMap;

it('maps both Awesemo 5 field classes, exact matches only', function () {
    expect(LegacyClassMap::replace('justinholtweb\\awesemo\\fields\\IconField'))->toBe(IconField::class)
        ->and(LegacyClassMap::replace(['type' => 'justinholtweb\\awesemo\\fields\\IconsField', 'name' => 'x']))->toBe(['type' => IconsField::class, 'name' => 'x'])
        ->and(LegacyClassMap::replace('justinholtweb\\awesemo\\fields\\IconFieldExtra'))->toBe('justinholtweb\\awesemo\\fields\\IconFieldExtra');
});

it('renames the field types in the fields table and project config, and a second run changes nothing', function () {
    $uid = (string) Str::uuid();
    $now = now()->format('Y-m-d H:i:s');

    DB::table(Table::FIELDS)->insert([
        'name' => 'Legacy icon', 'handle' => 'legacyIcon'.random_int(1000, 9999), 'context' => 'global',
        'type' => 'justinholtweb\\awesemo\\fields\\IconField', 'settings' => '{}', 'searchable' => false,
        'translationMethod' => 'none', 'dateCreated' => $now, 'dateUpdated' => $now, 'uid' => $uid,
    ]);

    $projectConfig = app(ProjectConfig::class);
    // Seeded the way a Craft 5 install left it, without Craft applying it as a field change.
    $projectConfig->muteEvents = true;
    $projectConfig->set("fields.$uid", ['name' => 'Legacy icon', 'type' => 'justinholtweb\\awesemo\\fields\\IconField'], 'test');
    $projectConfig->muteEvents = false;

    $migration = require dirname(__DIR__, 2).'/database/migrations/2026_11_27_000000_upgrade_to_craft_6.php';
    $migration->up();

    expect(DB::table(Table::FIELDS)->where('uid', $uid)->value('type'))->toBe(IconField::class)
        ->and($projectConfig->get("fields.$uid.type"))->toBe(IconField::class);

    $migration->up();

    expect(DB::table(Table::FIELDS)->where('uid', $uid)->value('type'))->toBe(IconField::class);
});

it('creates both tables on install, and the 5.0.1 migration is a no-op over them', function () {
    expect(Schema::hasTable('awesemo_artifacts'))->toBeTrue()
        ->and(Schema::hasTable('awesemo_customicons'))->toBeTrue();

    (require dirname(__DIR__, 2).'/database/migrations/m260930_000000_artifacts.php')->up();

    expect(Schema::hasTable('awesemo_artifacts'))->toBeTrue();
});
