# Awesemo

Font Awesome, managed — for Craft CMS 5.

One place decides which version the site is on. Everyone who writes anything gets a searchable
icon picker. Templates get one call that renders an icon properly, as a web font or as inline SVG,
and switching between those is a setting rather than a find-and-replace.

Free. No editions, no licence key.

It is the Craft answer to WordPress's *Better Font Awesome*, and then the parts a shortcode
plugin cannot do.

**Documentation:** [justinholt.com/plugins/craft-awesemo/docs](https://justinholt.com/plugins/craft-awesemo/docs)
— [installation](https://justinholt.com/plugins/craft-awesemo/docs/installation),
[configuration](https://justinholt.com/plugins/craft-awesemo/docs/configuration),
[usage](https://justinholt.com/plugins/craft-awesemo/docs/usage),
[troubleshooting](https://justinholt.com/plugins/craft-awesemo/docs/troubleshooting),
[FAQ](https://justinholt.com/plugins/craft-awesemo/docs/faq).

---

## What it does

**Chooses the version, once.** CDN (jsDelivr or cdnjs), a Font Awesome kit, a self-hosted package,
or nothing at all when the site already loads its own. Pin an exact release or follow a line like
`6`; either way the control panel can tell you which version is actually live.

**Removes the second copy.** Two copies of Font Awesome on one page is the most common way icons
break in a CMS: whichever stylesheet loads last owns the class names, and half the site goes
blank. Awesemo strips Font Awesome stylesheets and kit scripts that something else put on the
page, and never its own.

**Puts a picker everywhere an author writes.** A control-panel browser, an Icon field, a CKEditor
toolbar button and a Redactor toolbar button — all four search the same catalogue, so what an
author sees is the same wherever they are.

**Keeps old names working.** `fa fa-thumbs-o-up` renders as `fa-regular fa-thumbs-up`, through
Font Awesome's own v4 shim data. Nearly 400 retired names resolve on a stock free install.

**Renders three ways.** Web font, inline SVG (no stylesheet, no font download), or a `<use>`
reference into a sprite built from the icons this site actually uses.

**Says what is wrong.** A health screen for the things that fail silently: names that no longer
exist, a stylesheet subset that misses a style the content needs, a stale catalogue, an
unreachable CDN, SVG mode with no path data, another copy of Font Awesome in a template.

---

## Templates

```twig
{{ awesemo('user') }}                      {# fa-solid fa-user — the site default style #}
{{ awesemo('fa-regular fa-user') }}        {# any spelling of any version #}
{{ awesemo('brands:github') }}
{{ 'star'|awesemo({ size: '2x', fixedWidth: true }) }}
{{ awesemo('trash', { label: 'Delete this entry' }) }}   {# role=img + aria-label #}
{{ awesemo('spinner', { animation: 'spin' }) }}
{{ awesemo('star', { mode: 'svg' }) }}     {# this one inline, whatever the site default is #}

{{ entry.myIconField }}                    {# an Icon renders itself #}
{{ entry.myIconField.render({ size: 'lg' }) }}

{{ entry.body|awesemoIcons }}              {# upgrade icons already written in rich text #}
```

`craft.awesemo` has the rest: `icon()`, `render()`, `exists()`, `search()`, `styles()`,
`categories()`, `head()`, `css()`, `version()`, `source()`, `spriteUrl()`, `unicode()`.

Every icon is `aria-hidden="true"` unless you give it a `label`, at which point it becomes
`role="img"` with that label. That is the right default: nearly every icon in a CMS sits beside
text that already says what it means.

### Options

`mode` · `size` · `fixedWidth` · `listItem` · `rotate` · `flip` · `animation` · `spinReverse` ·
`border` · `pull` · `swapOpacity` · `inverse` · `class` · `label` · `title` · `id` · `color` ·
`tag`. Anything else you pass becomes an HTML attribute.

---

## Fields

**Icon** — one icon. The value is an `Icon`, which renders itself.
**Icons** — an ordered list of them.

Both can be restricted to particular styles, given a default, and optionally let the author set
size and fixed width per value.

Both are in GraphQL as an `AwesemoIcon` type — name, style, family, classes, code point, SVG path
data, a complete `<svg>`, or the same markup `{{ entry.icon }}` renders — so a headless front end
needs no Twig at all:

```graphql
myIconField { name classes viewBox paths svg html(mode: "webfont", size: "lg") }
```

Both can be written by GraphQL mutations, with any spelling a template accepts. An icon the
catalogue does not have is refused, wherever the value came from:

```graphql
save_blog_article_Entry(id: 12, myIconField: { name: "fa fa-thumbs-o-up" }) { id }
```

## GraphQL catalogue

For icons that do not live in a field, and for front ends that need to load the right version.
Give a schema the **Look up and search icons** scope (it can safely be the public schema: none of
it is private):

```graphql
{
  awesemoIcon(icon: "brands:github") { key svg }
  awesemoIcons(search: "arrow", style: "solid", limit: 12) { name label html }
  awesemoDelivery { version mode cssUrls jsUrls }
}
```

## MCP

On Craft 5.12.1 and later, Awesemo adds tools to Craft’s MCP server, so an AI agent can manage
icons the way an author does:

| Tool | Who | What |
|---|---|---|
| `awesemo_icons_search` | control panel users | Search the catalogue and uploaded icons |
| `awesemo_icon_get` | control panel users | Resolve any spelling, Font Awesome 4/5 names included; get the field value, the rich-text markup the editor inserts, Twig and rendered HTML |
| `awesemo_categories_list` | control panel users | Categories and styles to filter by |
| `awesemo_status` | Awesemo access | Source, installed version, render mode, catalogue state |
| `awesemo_health_check` | Awesemo access | The Health screen’s checks |
| `awesemo_usage_get` | Awesemo access | Where each icon is used, from the last scan |
| `awesemo_usage_scan` | *Manage the catalogue* | Run a usage scan |
| `awesemo_catalog_build` | *Manage the catalogue* | Rebuild the catalogue from the configured source |

Icon fields also work with Craft’s own `elements_get` and `elements_update`: values come back as
objects and go in with any spelling.

---

## Rich text

CKEditor and Redactor each get a toolbar button that opens the picker and inserts plain markup:

```html
<i class="fa-solid fa-user" data-awesemo="solid:user" aria-hidden="true"></i>
```

No shortcode, no reference tag, nothing needed at render time — which means an icon written this
way survives the plugin being removed, and moves between editors untouched. (Redactor gets a
`<span>` rather than an `<i>`, because Redactor rewrites `<i>` to `<em>`. Font Awesome renders
from the classes and does not care which element carries them.)

If the site later switches to inline SVG, `|awesemoIcons` upgrades everything an author already
wrote, in all three elements.

---

## Custom icons

Upload an SVG, give it a name, use it exactly like a Font Awesome one:

```twig
{{ awesemo('custom:acme-logo') }}
```

Uploads are sanitised on the way in — script, external references and event handlers removed —
and rendered inline, so they inherit `color` and `font-size` like every other icon.

---

## The console

```sh
php artisan awesemo:catalog:build          # download the icon list; --force, --if-stale
php artisan awesemo:catalog:info           # what is installed, and where it came from
php artisan awesemo:catalog:search coffee  # look a name up the way a template would
php artisan awesemo:icons:usage            # every icon this site references, and the dead ones
php artisan awesemo:icons:sprite           # build the subset sprite from that scan
php artisan awesemo:health:check           # exits non-zero on an error; --strict for warnings too
```

The Craft 5 names (`php craft awesemo/catalog/build` …) still work as aliases. Laravel's scheduler
rebuilds a stale catalogue weekly (`schedule:run` in cron); the CP's **Rebuild catalogue** and
**Scan the site** run as queued jobs.

`awesemo:health:check` in a deploy pipeline is the point: a build that would have shipped a page
of blank squares fails where somebody is looking.

---

## How it stores things

Two database tables: one for uploaded icons, one holding a copy of everything in
`storage/awesemo/` except the subset. The files are what requests read:

| File | What | Read by |
| --- | --- | --- |
| `runtime-<key>.json` | name → styles, aliases, shims | every render |
| `catalog-<key>.json` | labels, search terms, categories | the control panel |
| `paths-<key>.json` | SVG path data | only on a subset miss |
| `subset-<key>.json` | the icons this site has actually drawn | every SVG render |
| `sprite-<key>.svg` | the generated sprite | the browser |
| `usage.json` | the last usage scan | the sprite builder, the health screen |

On a stock Font Awesome 6 free install that is a 57 KB file on the hot path and a 1.4 MB one that
a normal request never opens. `<key>` hashes the source config, so changing version or kit builds
a new catalogue beside the old one — and changing back is instant.

The database copy is for hosts where `storage/` does not outlive the server: Craft Cloud,
containers, load-balanced servers. A server that lacks a file restores it from its row the first
time something asks, so a new container starts with the catalogue, the sprite and the usage scan
already there. Nothing is downloaded again. The subset is left out on purpose: each server
rebuilds its own from the path data, one icon at a time.

---

## Requirements

| Awesemo | Craft | PHP | Status |
| --- | --- | --- | --- |
| 6.0 | 6.0+ | 8.5+ | **Beta**, like Craft 6 |
| 5.2 | 5.3+ (MCP tools 5.12.1+) | 8.2+ | Stable |

No runtime dependencies. The CKEditor integration switches on when CKEditor is installed. There is
no Redactor on Craft 6, so Awesemo 6 has no Redactor integration; markup Redactor wrote still
renders and upgrades.

## Installation

```sh
composer require justinholtweb/craft-awesemo:^6.0@beta
php artisan craft:plugin/install awesemo
php artisan awesemo:catalog:build
```

Upgrading a Craft 5 site: update to Awesemo 5.2 on Craft 5 first, then move to Craft 6 and Awesemo
6. The migration renames the field classes; stored values, tables and settings carry over.

## Licence

See LICENSE.md.
