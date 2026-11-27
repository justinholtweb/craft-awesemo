<?php

declare(strict_types=1);

use CraftCms\Cms\Support\Json;
use JustinHoltWeb\Awesemo\Models\Icon;
use JustinHoltWeb\Awesemo\Models\RenderOptions;

describe('web font', function () {
    it('renders an aria-hidden <i> with the right classes by default', function () {
        $html = (string) awesemo()->icons->render('user');

        expect($html)->toContain('<i class="fa-solid fa-user', 'aria-hidden="true"', 'data-awesemo="solid:user"');
    });

    it('makes a labelled icon an image with a name', function () {
        $html = (string) awesemo()->icons->render('user', ['label' => 'Your account']);

        expect($html)->toContain('role="img"', 'aria-label="Your account"')->not->toContain('aria-hidden');
    });

    it('turns modifiers into the classes Font Awesome defines', function () {
        $html = (string) awesemo()->icons->render('user', [
            'size' => '2x', 'fixedWidth' => true, 'border' => true, 'pull' => 'left',
            'flip' => 'horizontal', 'rotate' => 90, 'animation' => 'spin', 'class' => 'text-red',
        ]);

        expect($html)->toContain('fa-2x', 'fa-fw', 'fa-border', 'fa-pull-left', 'fa-flip-horizontal', 'fa-rotate-90', 'fa-spin', 'text-red');
    });

    it('sends an arbitrary rotation through the custom property', function () {
        expect((string) awesemo()->icons->render('user', ['rotate' => '37']))
            ->toContain('fa-rotate-by')->toMatch('/--fa-rotate-angle:\s*37deg/');
    });

    it('applies colour inline, keeps template attributes, and treats a title as a tooltip', function () {
        $icons = awesemo()->icons;

        expect((string) $icons->render('user', ['color' => '#c00']))->toMatch('/style="[^"]*color:\s*#c00/')
            ->and((string) $icons->render('user', ['data-test' => 'yes', 'id' => 'my-icon']))->toContain('data-test="yes"', 'id="my-icon"')
            ->and((string) $icons->render('user', ['title' => 'Account']))->toContain('title="Account"', 'aria-hidden="true"');
    });

    it('keeps render options through a round trip through storage', function () {
        $again = Icon::fromValue(Icon::fromValue(['name' => 'user', 'style' => 'regular', 'options' => ['size' => 'lg', 'fixedWidth' => true]])->forStorage());

        expect($again?->options?->size)->toBe('lg')
            ->and($again->options->fixedWidth)->toBeTrue()
            ->and($again->style)->toBe('regular');
    });

    it('spells class names for a version change', function () {
        $plugin = awesemo();
        $plugin->getSettings()->version = '5.15.4';
        $plugin->sources->getSource(true);

        expect((new Icon(name: 'user', style: 'solid'))->getClasses())->toBe(['fas', 'fa-user']);
    });
});

describe('inline SVG and sprites', function () {
    it('renders a real path in SVG mode, keeping Font Awesome classes', function () {
        $html = (string) awesemo()->icons->render('user', ['mode' => 'svg', 'size' => 'lg']);

        expect($html)->toStartWith('<svg')
            ->toContain('viewBox="0 0 ', '<path fill="currentColor" d="M', 'focusable="false"', 'awesemo-icon', 'fa-solid', 'fa-lg');
    });

    it('makes a title inside an SVG a <title> element', function () {
        expect((string) awesemo()->icons->render('user', ['mode' => 'svg', 'title' => 'Account']))
            ->toContain('<title>Account</title>')->not->toContain('title="Account"');
    });

    it('populates a subset that stays a fraction of the full path data', function () {
        $plugin = awesemo();
        $plugin->svg->forgetSubset();
        (string) $plugin->icons->render('star', ['mode' => 'svg']);

        $subset = $plugin->catalog->filePath('subset');

        expect(Json::decodeIfJson((string) file_get_contents($subset)))->toHaveKey('solid:star')
            ->and(filesize($subset))->toBeLessThan(filesize($plugin->catalog->filePath('paths')) / 10);
    });

    it('points sprite mode at a symbol, and builds a sprite holding what it was given', function () {
        $plugin = awesemo();

        expect((string) $plugin->icons->render('user', ['mode' => 'sprite']))
            ->toContain('<use href="', '#solid-user')->not->toContain('viewBox');

        $result = $plugin->svg->buildSprite(['solid:user', 'brands:github']);

        expect($result['icons'])->toBe(2)
            ->and((string) $plugin->svg->readSprite())->toContain('id="solid-user"', 'id="brands-github"')
            ->and($plugin->svg->getSpriteUrl())->toContain('awesemo/sprite.svg?v=');
    });

    it('falls back to the web font when there is no path data', function () {
        expect(awesemo()->renderer->html(new Icon(name: 'user', style: 'thin'), ['mode' => 'svg']))->toStartWith('<i class=');
    });
});

describe('rich text', function () {
    it('upgrades web-font markup to SVG, keeping the author’s classes', function () {
        $renderer = awesemo()->renderer;
        $upgraded = $renderer->upgradeHtml('<p>Hello <i class="fa-solid fa-user" data-awesemo="solid:user"></i> world</p>', ['mode' => 'svg']);

        expect($upgraded)->toContain('<svg', '<p>Hello ', ' world</p>')
            ->and($renderer->upgradeHtml('<i class="fa-solid fa-user fa-2x my-brand"></i>', ['mode' => 'svg']))->toContain('my-brand', 'fa-2x');
    });

    it('upgrades Redactor’s <em> and the span form too', function () {
        $renderer = awesemo()->renderer;

        expect($renderer->upgradeHtml('<p><em class="fa-brands fa-apple"></em></p>', ['mode' => 'svg']))->toContain('<svg', 'fa-apple')
            ->and($renderer->upgradeHtml('<span class="fa-solid fa-star" data-awesemo="solid:star" aria-hidden="true"></span>', ['mode' => 'svg']))->toStartWith('<svg');
    });

    it('leaves markup that is not an icon alone, and never eats content', function () {
        $renderer = awesemo()->renderer;
        $plain = '<p><em>fa-not-a-thing</em> and <span class="fake">text</span></p>';
        $withContent = '<i class="fa-solid fa-user">text inside</i>';

        expect($renderer->upgradeHtml($plain, ['mode' => 'svg']))->toBe($plain)
            ->and($renderer->upgradeHtml($withContent, ['mode' => 'svg']))->toBe($withContent);
    });
});

describe('stored options are content, not code', function () {
    it('lets a stored value carry no attributes, element name, id or free-form CSS', function () {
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
        $html = (string) $icon->render(['mode' => 'webfont']);

        expect($html)->toStartWith('<i ')->toContain('fa-2x', 'fa-fw')
            ->not->toContain('onmouseover')->not->toContain('onclick')->not->toContain('onerror')
            ->not->toContain('onfocus')->not->toContain('onblur')->not->toContain('javascript')
            ->not->toContain('<img')->not->toContain('background');
    });

    it('keeps the presentational options', function () {
        expect(RenderOptions::sanitizeStored([
            'size' => 'lg', 'animation' => 'spin', 'rotate' => 90, 'flip' => 'both', 'pull' => 'left',
            'label' => 'Account', 'color' => '#c00', 'class' => 'one two', 'border' => 1, 'nonsense' => 'x',
        ]))->toBe([
            'size' => 'lg', 'animation' => 'spin', 'rotate' => '90', 'flip' => 'both', 'pull' => 'left',
            'label' => 'Account', 'color' => '#c00', 'class' => ['one', 'two'], 'border' => true,
        ]);
    });

    it('drops event handlers and broken attribute names from template options too', function () {
        $html = (string) awesemo()->icons->render('solid:user', [
            'mode' => 'webfont',
            'data-track' => 'nav',
            'onclick' => 'alert(1)',
            'x" onmouseover="alert(2)' => 'y',
        ]);

        expect($html)->toContain('data-track="nav"')->not->toContain('onclick')->not->toContain('onmouseover');
    });
});
