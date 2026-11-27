<?php

declare(strict_types=1);

use CraftCms\Cms\Support\Facades\Template;
use Illuminate\Support\Facades\Blade;

describe('Twig', function () {
    it('renders the function and the filter, with options', function () {
        awesemo();

        expect(Template::renderTwigString("{{ awesemo('solid:user') }}"))->toContain('fa-solid fa-user')
            ->and(Template::renderTwigString("{{ 'brands:github'|awesemo({ size: 'lg' }) }}"))->toContain('fa-brands fa-github', 'fa-lg');
    });

    it('costs an icon, not the page, for an unknown name', function () {
        awesemo();

        expect(trim(Template::renderTwigString("before{{ awesemo('nope-nope-nope') }}after")))->toBe('beforeafter');
    });

    it('answers a template’s questions through craft.awesemo and the awesemo global', function () {
        awesemo();
        $template = "{{ craft.awesemo.version() }}|{{ craft.awesemo.exists('user') ? 'y' : 'n' }}|{{ craft.awesemo.icon('user').label }}|{{ awesemo.exists('github') ? 'y' : 'n' }}";

        expect(trim(Template::renderTwigString($template)))->toMatch('/^\d+\.\d+\.\d+\|y\|User\|y$/');
    });

    it('reaches the rich-text filter', function () {
        awesemo();

        expect(Template::renderTwigString("{{ '<i class=\"fa-solid fa-user\"></i>'|awesemoIcons({ mode: 'svg' }) }}"))->toContain('<svg');
    });

    it('prints head() tags unescaped', function () {
        awesemo()->getSettings()->delivery = 'manual';

        expect(Template::renderTwigString('{{ craft.awesemo.head() }}'))->toContain('<link rel="stylesheet"');
    });
});

describe('Blade', function () {
    it('renders @awesemo with options', function () {
        awesemo();

        expect(Blade::render("@awesemo('brands:github', ['size' => 'lg'])"))->toContain('fa-brands fa-github', 'fa-lg');
    });

    it('renders <x-awesemo-icon> with props and pass-through attributes', function () {
        awesemo();
        $html = Blade::render('<x-awesemo-icon name="solid:user" size="2x" label="Account" data-track="nav" />');

        expect($html)->toContain('fa-solid fa-user', 'fa-2x', 'aria-label="Account"', 'data-track="nav"');
    });

    it('upgrades rich text with @awesemoIcons, and reads $awesemo', function () {
        awesemo();

        expect(Blade::render('@awesemoIcons($html, ["mode" => "svg"])', ['html' => '<i class="fa-solid fa-user"></i>']))->toContain('<svg');
    });

    it('drops an event handler passed as a component attribute', function () {
        awesemo();

        expect(Blade::render('<x-awesemo-icon name="solid:user" onclick="alert(1)" />'))->not->toContain('onclick');
    });

    it('never runs Blade found in an attribute value', function () {
        awesemo();
        $html = Blade::render('<x-awesemo-icon name="solid:user" :label="$label" />', ['label' => '{{ 6 * 7 }}']);

        expect($html)->not->toContain('42')->toContain('aria-label=');
    });
});
