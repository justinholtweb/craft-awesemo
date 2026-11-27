<?php

declare(strict_types=1);

use CraftCms\Cms\Support\Facades\Path;
use CraftCms\Cms\Support\Facades\Template;
use CraftCms\Cms\View\TemplateMode;
use Illuminate\Support\Facades\Route;

/*
 | The whole front-end path, through the real `craft.web` middleware group the plugin pushes onto:
 | a Twig page that prints `head()`, with somebody else's Font Awesome hard-coded in it.
 */

beforeEach(function () {
    awesemo();

    $this->template = Path::siteTemplates().'/_awesemo-test-page.twig';
    @mkdir(dirname($this->template), 0775, true);
    file_put_contents($this->template,
        '<html><head>{{ head() }}<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css"></head>'
        .'<body>{{ awesemo("solid:user") }}{{ endBody() }}</body></html>',
    );

    Route::middleware(['craft', 'craft.web'])->get('awesemo-test-page', fn () => response(
        Template::renderPageTemplate('_awesemo-test-page', templateMode: TemplateMode::Site),
    ));

    Route::middleware(['craft', 'craft.web'])->get('awesemo-test-json', fn () => response()->json(['css' => 'font-awesome/5.15.4/css/all.min.css']));
});

afterEach(function () {
    @unlink($this->template);
});

it('puts its stylesheet on a site page and strips the other copy', function () {
    $html = $this->get('/awesemo-test-page')->assertOk()->getContent();
    $ours = awesemo()->sources->getSource()->cssUrls[0];

    expect($html)->toContain($ours, '<i class="fa-solid fa-user"')
        ->not->toContain('font-awesome/5.15.4');
});

it('leaves the other copy alone when dedupe is off', function () {
    awesemo()->getSettings()->dedupe = false;

    expect($this->get('/awesemo-test-page')->getContent())->toContain('font-awesome/5.15.4');
});

it('registers nothing in manual mode, which head() then prints on request', function () {
    awesemo()->getSettings()->delivery = 'manual';
    $ours = awesemo()->sources->getSource()->cssUrls[0];

    expect($this->get('/awesemo-test-page')->getContent())->not->toContain($ours);
});

it('never touches a response that is not HTML', function () {
    expect($this->get('/awesemo-test-json')->json('css'))->toBe('font-awesome/5.15.4/css/all.min.css');
});

it('serves the sprite with a long cache life, and 404s without one or with the route off', function () {
    $plugin = awesemo();
    $plugin->svg->buildSprite(['solid:user']);

    $this->get('/awesemo/sprite.svg')
        ->assertOk()
        ->assertHeader('Content-Type', 'image/svg+xml')
        ->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');

    $plugin->getSettings()->spriteRoute = false;
    $this->get('/awesemo/sprite.svg')->assertNotFound();
});
