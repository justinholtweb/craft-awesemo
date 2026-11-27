<?php

declare(strict_types=1);

use CraftCms\Cms\Edition;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Facades\UserGroups;
use CraftCms\Cms\Support\Facades\UserPermissions;
use CraftCms\Cms\User\Elements\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use JustinHoltWeb\Awesemo\Jobs\BuildCatalog;
use JustinHoltWeb\Awesemo\Jobs\ScanUsage;
use JustinHoltWeb\Awesemo\Plugin;

use function CraftCms\Cms\cp_url;

/*
 | The control panel: every screen and endpoint, as an admin, as a control panel user with no
 | access to Awesemo (who still uses the picker in fields), and as someone with access to Awesemo
 | but not *Manage the catalogue*. The same split as Awesemo 5.
 */

function awesemoAdmin(): User
{
    $user = User::find()->admin()->one();
    expect($user)->toBeInstanceOf(User::class);

    return $user;
}

/** An active non-admin with exactly these permissions, plus `accessCp`. */
function awesemoUser(array $permissions): User
{
    $user = new User(['username' => 'editor', 'email' => 'editor@example.com', 'active' => true]);
    expect(Elements::saveElement($user))->toBeTrue();

    $permissions = ['accessCp', ...$permissions];

    // On Team every non-admin shares the Team group's permissions; per-user ones are Pro.
    if (Edition::get() === Edition::Team) {
        UserPermissions::saveGroupPermissions(UserGroups::getTeamGroup()->id, $permissions);
    } else {
        UserPermissions::saveUserPermissions($user->id, $permissions);
    }

    return User::find()->id($user->id)->status(null)->one();
}

const AWESEMO_SCREENS = ['awesemo/icons', 'awesemo/usage', 'awesemo/health'];

const AWESEMO_MANAGE_POSTS = ['awesemo/icons/build', 'awesemo/icons/clear', 'awesemo/usage/scan', 'awesemo/usage/sprite'];

beforeEach(function () {
    Plugin::getInstance()->catalog->ensureBuilt();
});

it('shows every screen to an admin', function () {
    $this->actingAs(awesemoAdmin());

    $this->get(cp_url('awesemo'))->assertRedirect(cp_url('awesemo/icons'));
    $this->get(cp_url('awesemo/icons'))->assertOk()->assertSee('data-awesemo-browser', false);
    $this->get(cp_url('awesemo/usage'))->assertOk();
    $this->get(cp_url('awesemo/health'))->assertOk()->assertSee('awesemo-issue', false);
    $this->get(cp_url('awesemo/custom'))->assertOk();
    $this->get(cp_url('awesemo/custom/new'))->assertOk()->assertSee('awesemo-form', false)->assertSee('multipart', false);
    $this->get(cp_url('settings/plugins/awesemo'))->assertOk();
});

it('keeps the screens from a CP user without access to Awesemo, but not the picker', function () {
    $this->actingAs(awesemoUser([]));

    foreach ([...AWESEMO_SCREENS, 'awesemo/custom', 'awesemo/custom/new'] as $path) {
        $this->get(cp_url($path))->assertForbidden();
    }

    $this->getJson(cp_url('awesemo/icons/list').'?search=user&limit=3')
        ->assertOk()
        ->assertJsonStructure(['icons' => [['name', 'label', 'key', 'classes', 'styles', 'custom']], 'total', 'styles', 'categories']);

    $this->getJson(cp_url('awesemo/icons/render').'?icon=solid:user')
        ->assertOk()
        ->assertJsonStructure(['key', 'classes', 'svg', 'html', 'label']);
});

it('lets Awesemo users look, and only managers change anything', function () {
    Bus::fake();
    $this->actingAs(awesemoUser(['accessPlugin-awesemo']));

    foreach (AWESEMO_SCREENS as $path) {
        $this->get(cp_url($path))->assertOk();
    }

    foreach (AWESEMO_MANAGE_POSTS as $path) {
        $this->post(cp_url($path))->assertForbidden();
    }

    $this->get(cp_url('awesemo/custom'))->assertForbidden();
    $this->post(cp_url('awesemo/custom/save'), ['name' => 'x', 'svg' => '<svg viewBox="0 0 1 1"><path d="M0 0h1v1z"/></svg>'])->assertForbidden();

    // The manage buttons aren't drawn for them either.
    $this->get(cp_url('awesemo/icons'))->assertDontSee(cp_url('awesemo/icons/build'), false);

    Bus::assertNothingDispatched();
});

it('lets a manager use everything without being an admin', function () {
    Bus::fake();
    $this->actingAs(awesemoUser(['accessPlugin-awesemo', Plugin::PERMISSION_MANAGE]));

    $this->get(cp_url('awesemo/custom'))->assertOk();
    $this->post(cp_url('awesemo/icons/build'))->assertRedirect(cp_url('awesemo/icons'));

    Bus::assertDispatched(BuildCatalog::class);
});

it('queues a catalogue build and a usage scan instead of running them in the request', function () {
    Bus::fake();
    $this->actingAs(awesemoAdmin());

    $this->post(cp_url('awesemo/icons/build'), ['force' => '1'])->assertRedirect(cp_url('awesemo/icons'));
    $this->post(cp_url('awesemo/usage/scan'))->assertRedirect(cp_url('awesemo/usage'));

    Bus::assertDispatched(BuildCatalog::class, fn (BuildCatalog $job) => $job->force === true);
    Bus::assertDispatched(ScanUsage::class);

    $this->postJson(cp_url('awesemo/icons/build'))->assertOk()->assertJson(['queued' => true]);
});

it('scans in the request when asked to, then shows the results and builds a sprite', function () {
    $this->actingAs(awesemoAdmin());

    $this->post(cp_url('awesemo/usage/scan'), ['now' => '1'])->assertRedirect(cp_url('awesemo/usage'));
    expect(Plugin::getInstance()->usage->cached())->not->toBeNull();

    $this->get(cp_url('awesemo/usage'))->assertOk()->assertSee('Distinct icons');
    // A sprite needs path data and scanned icons; either it builds, or it says why it couldn't.
    $sprite = $this->postJson(cp_url('awesemo/usage/sprite'));
    expect($sprite->status())->toBeIn([200, 400])
        ->and((string) $sprite->json('message'))->not->toBe('');
});

it('clears the catalogue', function () {
    $this->actingAs(awesemoAdmin());

    $this->post(cp_url('awesemo/icons/clear'))->assertRedirect(cp_url('awesemo/icons'));
    expect(Plugin::getInstance()->catalog->getIsBuilt())->toBeFalse();
});

it('searches like the picker, with the shape every picker reads', function () {
    $this->actingAs(awesemoAdmin());

    $data = $this->getJson(cp_url('awesemo/icons/list').'?search=user&limit=5')->assertOk()->json();

    expect($data['icons'][0]['key'])->toBe('solid:user')
        ->and($data['icons'][0]['classes'])->toBe('fa-solid fa-user')
        ->and($data['icons'])->toHaveCount(5)
        ->and($data['total'])->toBeGreaterThan(5)
        ->and($data['styles'])->toContain('solid', 'brands')
        ->and($data['categories'])->not->toBeEmpty();

    $brands = $this->getJson(cp_url('awesemo/icons/list').'?style=brands&limit=10')->json('icons');

    foreach ($brands as $icon) {
        expect($icon['key'])->toStartWith('brands:');
    }

    // Never more than a page, however much is asked for.
    expect($this->getJson(cp_url('awesemo/icons/list').'?limit=100000')->json('icons'))->toHaveCount(500);
});

it('renders one icon, legacy names included, and drops anything but presentational options', function () {
    $this->actingAs(awesemoAdmin());

    $this->getJson(cp_url('awesemo/icons/render').'?icon='.urlencode('fa fa-thumbs-o-up'))
        ->assertOk()
        ->assertJson(['found' => true, 'key' => 'regular:thumbs-up', 'classes' => 'fa-regular fa-thumbs-up']);

    $html = $this->getJson(cp_url('awesemo/icons/render').'?icon=solid:user&options[size]=2x&options[onclick]=alert(1)&options[tag]=script')->json('html');

    expect($html)->toContain('fa-2x')->not->toContain('onclick')->not->toContain('<script');

    $this->getJson(cp_url('awesemo/icons/render').'?icon=definitely-not-an-icon')->assertOk()->assertJson(['found' => false]);
});

it('uploads a custom icon, sanitised, and edits and deletes it', function () {
    $this->actingAs(awesemoAdmin());

    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><script>alert(1)</script><path d="M0 0h24v24H0z" onclick="alert(2)"/></svg>';

    $this->post(cp_url('awesemo/custom/save'), [
        'label' => 'Acme',
        'keywords' => 'logo, brand',
        'file' => UploadedFile::fake()->createWithContent('acme-logo.svg', $svg),
    ])->assertRedirect(cp_url('awesemo/custom'));

    $icon = Plugin::getInstance()->customIcons->find('acme-logo');

    expect($icon)->not->toBeNull()
        ->and($icon->body)->toContain('<path')->not->toContain('script')->not->toContain('onclick')
        ->and($icon->keywords)->toBe(['logo', 'brand'])
        ->and([$icon->width, $icon->height])->toBe([24, 24]);

    $this->get(cp_url('awesemo/custom'))->assertOk()->assertSee('custom:acme-logo');
    $this->get(cp_url('awesemo/custom/'.$icon->id))->assertOk()->assertSee('viewBox 0 0 24 24');

    // Renaming without new artwork keeps the drawing.
    $this->post(cp_url('awesemo/custom/save'), ['iconId' => $icon->id, 'name' => 'acme', 'label' => 'Acme'])->assertRedirect(cp_url('awesemo/custom'));
    expect(Plugin::getInstance()->customIcons->findById($icon->id)?->body)->toBe($icon->body);

    $this->post(cp_url('awesemo/custom/'.$icon->id.'/delete'))->assertRedirect(cp_url('awesemo/custom'));
    expect(Plugin::getInstance()->customIcons->findById($icon->id))->toBeNull();
});

it('sends a bad upload back to the form with the reason and what was typed', function () {
    $this->actingAs(awesemoAdmin());

    $this->from(cp_url('awesemo/custom/new'))
        ->post(cp_url('awesemo/custom/save'), ['name' => 'broken', 'label' => 'Broken', 'svg' => '<div>not an svg</div>'])
        ->assertRedirect(cp_url('awesemo/custom/new'))
        ->assertSessionHasErrors('body');

    $this->from(cp_url('awesemo/custom/new'))
        ->post(cp_url('awesemo/custom/save'), ['name' => 'empty'])
        ->assertSessionHasErrors('body');

    $this->postJson(cp_url('awesemo/custom/save'), ['name' => 'huge', 'svg' => '<svg>'.str_repeat(' ', 600000).'</svg>'])
        ->assertStatus(400);

    expect(Plugin::getInstance()->customIcons->find('broken'))->toBeNull();
});

it('hides custom icons entirely while they are switched off', function () {
    $this->actingAs(awesemoAdmin());
    $settings = Plugin::getInstance()->getSettings();
    $settings->allowCustomIcons = false;

    try {
        $this->get(cp_url('awesemo/custom'))->assertNotFound();
        $this->post(cp_url('awesemo/custom/save'), ['name' => 'x'])->assertNotFound();
    } finally {
        $settings->allowCustomIcons = true;
    }
});

it('shows only the chosen source’s own settings, and refreshes when the source changes', function () {
    $this->actingAs(awesemoAdmin());

    /** Whether the settings field for a control path is hidden in a refreshed form. */
    $hidden = function (string $source, string $setting): bool {
        $nodes = $this->postJson(cp_url('settings/plugins/awesemo/render-ui'), ['values' => ['source' => $source], 'scope' => ['settings']])
            ->assertOk()
            ->json('ui.nodes');

        foreach ($nodes as $node) {
            if (($node['control']['path'] ?? null) === ['settings', $setting]) {
                return (bool) ($node['props']['hidden'] ?? false);
            }
        }

        throw new RuntimeException("No field for $setting.");
    };

    expect($hidden('cdn', 'cdnProvider'))->toBeFalse()
        ->and($hidden('cdn', 'kitCode'))->toBeTrue()
        ->and($hidden('kit', 'kitCode'))->toBeFalse()
        ->and($hidden('kit', 'cdnProvider'))->toBeTrue()
        ->and($hidden('local', 'localPath'))->toBeFalse()
        ->and($hidden('local', 'localUrl'))->toBeFalse()
        ->and($hidden('none', 'localPath'))->toBeTrue()
        ->and($hidden('none', 'version'))->toBeFalse();
});

it('saves settings through Craft’s settings screen and shows cross-field errors', function () {
    $this->actingAs(awesemoAdmin());

    $this->postJson(cp_url('settings/plugins/awesemo'), ['settings' => [
        'source' => 'cdn',
        'navLabel' => 'Icons',
        'cssFiles' => ['solid', 'brands'],
        'scheduleCatalogRefresh' => false,
    ]])->assertOk();

    $settings = Plugin::getInstance()->getSettings();

    expect($settings->navLabel)->toBe('Icons')
        ->and($settings->cssFiles)->toBe(['solid', 'brands'])
        ->and($settings->scheduleCatalogRefresh)->toBeFalse();

    // Last: in one process a refused save leaves its values on the shared settings model, which
    // real requests never see.
    $this->postJson(cp_url('settings/plugins/awesemo'), ['settings' => ['source' => 'kit', 'kitCode' => '']])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['settings.kitCode']);

    $this->postJson(cp_url('settings/plugins/awesemo'), ['settings' => ['source' => 'cdn', 'navIconSvg' => '/etc/passwd']])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['settings.navIconSvg']);
});
