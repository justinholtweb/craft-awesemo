<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use JustinHoltWeb\Awesemo\Database\Tables;
use JustinHoltWeb\Awesemo\Services\Icons;

/*
 | Issue #1: a new container — storage/ gone, the database still there. Testbench rolls the
 | database back after each test, so every test builds (from the local file, no download) first.
 */

function dropLocal(array $names): void
{
    $plugin = awesemo();

    foreach ($names as $name) {
        @unlink($plugin->artifacts->path($name));
    }

    $plugin->catalog->forget();
    $plugin->artifacts->forget();
}

it('keeps every artifact in the database as well as on disk', function () {
    $plugin = awesemo();
    $plugin->catalog->build(null, true);

    foreach (['runtime', 'catalog', 'paths'] as $kind) {
        expect(DB::table(Tables::ARTIFACTS)->where('name', $plugin->catalog->fileName($kind))->exists())->toBeTrue();
    }
});

it('restores the catalogue with no rebuild and the same build time', function () {
    $plugin = awesemo();
    $plugin->catalog->build(null, true);
    $before = $plugin->catalog->info();

    dropLocal(array_map(fn ($kind) => $plugin->catalog->fileName($kind), ['runtime', 'catalog', 'paths']));
    expect(is_file($plugin->catalog->filePath('runtime')))->toBeFalse();

    $after = $plugin->catalog->info();

    expect($after['built'])->toBeTrue()
        ->and($after['icons'])->toBe($before['icons'])
        ->and($after['searchable'])->toBe($before['searchable'])
        ->and(abs((int) $after['builtAt'] - (int) $before['builtAt']))->toBeLessThanOrEqual(2);
});

it('searches, resolves shims and draws SVG straight after a restore', function () {
    $plugin = awesemo();
    $plugin->catalog->build(null, true);
    dropLocal(array_map(fn ($kind) => $plugin->catalog->fileName($kind), ['runtime', 'catalog', 'paths']));

    expect($plugin->catalog->search('user')['icons'][0]->name)->toBe('user')
        ->and((new Icons)->resolve('fa fa-thumbs-o-up', false)?->name)->toBe('thumbs-up')
        ->and($plugin->svg->getHasPathData())->toBeTrue();
});

it('restores the sprite with the same cache-buster on every server, and the usage scan', function () {
    $plugin = awesemo();
    $plugin->catalog->build(null, true);
    $plugin->svg->buildSprite(['solid:user']);
    $built = filemtime($plugin->svg->spritePath());
    $plugin->usage->scan();

    dropLocal([$plugin->svg->spriteName(), 'usage.json']);

    expect((string) $plugin->svg->readSprite())->toContain('id="solid-user"')
        ->and(abs(filemtime($plugin->svg->spritePath()) - $built))->toBeLessThanOrEqual(2)
        ->and($plugin->usage->cached())->toBeArray();
});

it('builds the catalogue itself when there is nothing anywhere', function () {
    $plugin = awesemo();
    $plugin->catalog->clear();
    Cache::forget('awesemo:build:'.$plugin->sources->getSource()->getKey().':failed');

    expect($plugin->catalog->getIsBuilt())->toBeFalse()
        ->and($plugin->catalog->ensureBuilt())->toBeTrue()
        ->and($plugin->catalog->info()['icons'])->toBeGreaterThan(500);
});
