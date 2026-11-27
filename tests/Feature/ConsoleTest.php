<?php

declare(strict_types=1);
use Illuminate\Console\Scheduling\Schedule;

it('builds, reports and searches the catalogue from Artisan', function () {
    awesemo();

    $this->artisan('awesemo:catalog:build')->expectsOutputToContain('Already built')->assertSuccessful();
    $this->artisan('awesemo:catalog:info')->expectsOutputToContain('Version live')->assertSuccessful();
    $this->artisan('awesemo:catalog:search', ['query' => 'user', '--limit' => 3])->expectsOutputToContain('user')->assertSuccessful();
});

it('only rebuilds a fresh catalogue when it is stale', function () {
    awesemo();

    $this->artisan('awesemo:catalog:build', ['--if-stale' => true])->expectsOutputToContain('fresh')->assertSuccessful();

    awesemo()->getSettings()->catalogMaxAge = 1;
    touch(awesemo()->catalog->filePath('runtime'), time() - 60);
    awesemo()->catalog->forget();

    $this->artisan('awesemo:catalog:build', ['--if-stale' => true])->expectsOutputToContain('Catalogued')->assertSuccessful();
});

it('keeps the Awesemo 5 command names as aliases', function () {
    awesemo();

    $this->artisan('craft:awesemo/catalog/info')->assertSuccessful();
});

it('scans usage and builds a sprite', function () {
    awesemo();

    $this->artisan('awesemo:icons:usage')->expectsOutputToContain('icons across')->assertSuccessful();
    awesemo()->svg->buildSprite(['solid:user']);
});

it('clears the catalogue', function () {
    awesemo();

    $this->artisan('awesemo:catalog:clear')->expectsOutputToContain('Cleared')->assertSuccessful();
    expect(awesemo()->catalog->getIsBuilt())->toBeTrue(); // awesemo() rebuilt it, for later tests
});

it('fails the health check on an error, and passes otherwise', function () {
    awesemo();
    $this->artisan('awesemo:health:check')->assertSuccessful();

    // Clear the catalogue on disk and in the database, with the source unreachable.
    awesemo()->catalog->clear();
    awesemo()->getSettings()->source = 'local';
    awesemo()->getSettings()->localPath = '/nowhere-'.uniqid();
    awesemo()->sources->getSource(true);

    $this->artisan('awesemo:health:check')->assertFailed();
});

it('schedules a weekly stale-catalogue rebuild, off by setting', function () {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn ($event) => str_contains((string) $event->command, 'awesemo:catalog:build'));

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('0 0 * * 0')
        ->and($events->first()->filtersPass(app()))->toBeTrue();

    awesemo()->getSettings()->scheduleCatalogRefresh = false;

    expect($events->first()->filtersPass(app()))->toBeFalse();
});
