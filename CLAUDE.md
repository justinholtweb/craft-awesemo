# Awesemo 6 — Craft CMS 6 Plugin (branch `6.0.0`)

This worktree is the **native Craft 6 port** (no Yii adapter). Craft 5 lives on `main` / `5.x` in
`~/Sites/craft-awesemo`. Tool names, GraphQL shapes, stored field JSON and tables are identical
across the two lines; keep them that way.

## Project Overview

Awesemo is Font Awesome management for Craft CMS: one place chooses the version, every author
gets a picker, and templates get one call that renders an icon as a web font, an inline SVG or a
sprite reference. Distributed as `justinholtweb/craft-awesemo`. **Free — no editions, no
licensing code.**

Reference point: the WordPress *Better Font Awesome* plugin. Same four ideas — one version,
no typed class names, duplicates removed, old names still working — plus inline SVG, a subset
sprite, a usage scan and a health screen, which a shortcode plugin cannot do.

The name is spelled **Awesemo** (the user chose that spelling over "Awesomo"); the repo directory
is `craft-awesemo`, with a `craft-awesomo` symlink beside it because the working directory was
created under the older spelling.

## Tech Stack

- **PHP 8.5**, **Craft CMS 6.0.0-beta.1+** on Laravel 13. No `craftcms/yii2-adapter`, no `yiisoft/*`
  — `~/Sites/plugin-testing-craft6/bin/port-check craft-awesemo` enforces it.
- Twig **and** Blade: `awesemo()` / `|awesemoIcons` in Twig, `@awesemo` / `<x-awesemo-icon>` in
  Blade, `awesemo.…` as a template global in both. Markup is `HtmlString` (safe in both).
- No build step anywhere. The field control is an unbundled ES module Vue component
  (`resources/modules/picker-control.js`) importing `vue` and `@craftcms/cp` from the CP's import
  map (`Cp::sharedModules()`); `resources/js/awesemo-cp.js` registers it with
  `window.Cp.booting(app => app.$components.register('awesemo:picker', …))`.
- Laravel services: `Http` client (Fetcher), `Cache::lock()` (catalogue build), queued jobs
  (`Jobs\BuildCatalog`, `Jobs\ScanUsage`), the scheduler (weekly `awesemo:catalog:build
  --if-stale`), `craft.web` middleware (`DeliverFontAwesome`), `Events\CatalogBuilt`.

## Architecture

### Namespace & package

- Namespace: `JustinHoltWeb\Awesemo` (Craft 5: `justinholtweb\awesemo`; the upgrade migration renames the field classes)
- Package: `justinholtweb/craft-awesemo`
- Handle: `awesemo`

### Three artifacts, not one

`services\Catalog` writes `storage/awesemo/`:

- `runtime-<key>.json` — name → styles, aliases, shims. ~57 KB. Read on **every** render.
- `catalog-<key>.json` — labels, terms, categories. ~200 KB. CP only.
- `paths-<key>.json` — SVG path data. ~1.4 MB. Read only on a `subset-<key>.json` miss.

That split is the whole performance story: a front-end request that renders twelve icons reads
twelve icons' worth of JSON, never two thousand. `subset-…` grows under `flock` as new icons are
drawn.

**Every artifact except the subset is also a row in `awesemo_artifacts`** (`services\Artifacts`).
The file is the hot path; the row is what survives `storage/` being thrown away, which on Craft
Cloud is every new container (issue #1). A missing file is restored from its row on first read
and `touch`ed to the row's `dateUpdated`, so the sprite's `?v=` and "built at" agree across
servers. Anything that reads an artifact goes through `Artifacts::local()` / `Catalog::localFile()`,
never a bare `is_file()`. A bare `is_file()` sees an empty disk as "never built". With nothing in
either place, `Catalog::ensureBuilt()` (mutex, 5-minute failure backoff) builds on the first
picker request.

`<key>` is `Source::keyFor(type, requestedVersion, identity)` — hashed from the version that was
*asked for*, never the one that came back. It has to be computable before anything has resolved
anything, because resolving reads the catalogue. (An earlier version keyed on the resolved
version and recursed until the stack died.)

### Where the icon data actually comes from

Three files on the CDN, and only one of them is documented anywhere obvious:

1. `metadata/icon-families.json` (or `icons.json`) — names, labels, styles by licence, search
   terms, unicode, SVG paths.
2. `metadata/categories.yml` — **categories live here and nowhere else.** An icon browser that
   reads only the icon metadata can search but not browse.
3. `css/v4-shims.css` — **the v4 shim table.** There is no `shims.json` in the npm package; the
   stylesheet's `.fa.fa-old { font-weight: 400 }` + `.fa.fa-old { --fa: "\f164" }` pairs are the
   data, and the code point is what identifies the modern icon.

`css/all.css` parsing is the fallback that makes kits and hand-installed packages searchable at
all. It cannot know styles — a stylesheet does not say — so everything is claimed as solid,
brands are recovered from `brands.css`, and the runtime index records `sd: false` so nothing
later uses those style lists to tell an author their icon is unavailable.

### Rendering

`services\Renderer` is the only thing that turns an icon into markup, and every caller hands it
the same `RenderOptions`. `webfont` → `<i class="fa-solid fa-user">`, `svg` → inline path,
`sprite` → `<use href="/awesemo/sprite.svg#solid-user">`. SVG and sprite fall back to the web
font when there is no path data rather than rendering nothing.

Class spelling is version-aware in one function, `helpers\Names::styleClasses()`: `fa` on v4,
`fas` on v5, `fa-solid` (+ family) on v6/7.

### GraphQL

`gql\types\IconType` is the `AwesemoIcon` object both fields return (`IconsField` as a list).
Its markup fields go through `Icon::render()`, so a query and a template never disagree, and the
expensive ones (`paths`, `svg`, `html`) only run when selected. Render arguments are a fixed,
presentational list — no free-form attributes from API clients. No GraphQL permission of its own:
an icon is readable wherever its entry is. `tests/integration/graphql.php` builds a throwaway
channel and runs real queries through `Gql::executeQuery()`.

### GraphQL catalogue and mutations (5.2.0)

`gql\queries\AwesemoQueries` adds `awesemoIcon`, `awesemoIcons` and `awesemoDelivery` behind the
`awesemoIcons:read` scope — public-safe, it is Font Awesome's metadata. Fields take
`gql\types\IconInputType` (`AwesemoIconInput`) for mutations; its `normalizeValue` resolves any
spelling before storage and keeps an unresolvable name as written so **field validation** names it.
`IconField::validateIcons()` only checks a *changed* value (`isFieldDirty`), so an icon a later
Font Awesome drops never blocks an unrelated save. Errors go under the bare handle — Craft keys
them that way whatever you pass.

### MCP (5.2.0, Craft 5.12.1+)

`mcp\AwesemoTools` — eight `awesemo_*` tools, registered only when `Plugin::mcpAvailable()`, so
`^5.3` stays installable. Names are final (public approvals are stored by name) and shared with
6.x. Plugin services come from `Plugin::getInstance()`, never constructor injection — the MCP
container would autowire fresh, unconfigured copies. `helpers\Presenter` is the one output shape
for MCP *and* the GraphQL catalogue.

Icon fields reach core's `elements_*` tools two ways, neither needing a 5.12-only interface: input
schema is **inferred from `getContentGqlMutationArgumentType()`**, and output is rewritten in an
`ElementSerializer::EVENT_SERIALIZING` listener (`Plugin::serializeIconFields()`). A line in
`CollectingServerInstructions` tells agents to insert `richText` markup, identical to the CKEditor
button's.

### Rich text stores markup, not a reference tag

Unlike `[[project_craft_legs]]` and `[[craft-eye project]]`, there is no element and no ref tag:
an icon is small enough that the markup *is* the storage. Content survives the plugin being
removed and moves between editors untouched. `|awesemoIcons` upgrades that markup to SVG at render
time, which is what stops "switch to SVG mode" from orphaning everything already written.

## Traps found while building this

Craft 6 port:

- **Fields must not implement `InputSchemaFieldInterface`.** Core passes such a field the raw value
  through `normalizeValue()`, so `fa fa-thumbs-o-up` would be stored unresolved. Without it, core
  infers the schema from `AwesemoIconInput` and runs its normaliser, as on 5.2.
- **A Blade component that returns a string is compiled as a template**, so `{{ … }}` in an
  attribute value would run. `<x-awesemo-icon>` renders through a one-line view file instead.
- **`Html::tag()` puts `class` last** in Craft 6; the renderer puts it first so output matches 5.x
  byte for byte.
- **Inertia client-side visits don't re-render `<head>`**, so CP screens link the Font Awesome
  stylesheet in their own content and the control adds `cssUrls` itself.
- **Probing CP routes with `X-Inertia` and no version header answers 409.** Use plain requests.

Craft 5:

- **Redactor rewrites `<i>` to `<em>`** on the way out (`replaceTags`), and the rename takes
  `data-awesemo` and `aria-hidden` with it, because HTML Purifier then sees unknown attributes on
  an element nothing declared them for. The Redactor plugin inserts a `<span>` instead; Font
  Awesome renders from the classes and does not care. `upgradeHtml()` and `PurifierSupport` cover
  `i`, `span` *and* `em` so sites that already ran one keep working.
- **A Garnish modal blurs Redactor**, so `insertion.insertHtml()` after the picker closes has no
  caret and silently does nothing. `selection.save()` before opening, `selection.restore()` before
  inserting.
- **`inputHtml()` is already inside the `fields` namespace.** Namespacing the id or name again
  gives `fields[fields][handle]` and an id nothing can find — the field renders, the JS never
  binds, and the only symptom is a button that does nothing. Output the raw handle; pass
  `namespaceInputId()` separately for the `{% js %}` block.
- **CKEditor's inline button is disabled when the selection is a block widget**, which is correct
  and looks exactly like a broken button. Test with the caret in a paragraph.
- **`categories.yml` and `v4-shims.css`** — see above. Both are easy to conclude do not exist.
- **The Docker mount lags a write by a second or two.** `php -l` inside the container against a
  file just written on the host can report a phantom "unexpected end of file"; the same lint
  passes a moment later. Do not go hunting for an unbalanced brace that is not there.
- **PHP 8 identifiers eat curly quotes** — `"“$input” parses"` parses as the variable `$input”`.
  Same family as the note in `[[craft-plugin-gotchas]]`; concatenate instead.
- **`Html::renderTagAttributes` normalises inline styles**, so an assertion on `color:#c00` fails
  against the emitted `color: #c00;`. Match the declaration, not the spacing.
- **A denied GraphQL schema can answer `{"data":[]}` with no error** for a field it lacks. Assert
  that the field's data is empty, not that an error came back.
- **`new Entry()` has no field layout**, so `setFieldValue()` on it throws. Field-level checks need
  a fixture entry type (`graphql.php` / `mcp.php` build one).
- **`Gql::flushCaches()` between two queries in one process breaks the second** with "multiple
  types named QueryArgument" once the first schema could read entries: `QueryArgument` is a
  static singleton the flush does not reset. Run the no-access schema first, flush once, then
  every query for the reader without flushing again.

See also `[[craft-plugin-gotchas]]` in the shared memory for family-wide traps.

## The icon

`resources/icon.svg` is A.W.E.S.O.M.-O 4000 — a robot made of cardboard boxes, carrying the three things
that identify him: a fake speaker, the name written across the chest, and a blinking red light.
Pixel & Tonic have said they have no issue with the character. Accent `#4C7DDA`, mark in `#FEFEFE`, on the family's rounded tile (`rx="22.44"`).

Eyes, mouth, speaker, lettering and the tape strip are the **tile showing through** — punched with
`fill-rule="evenodd"` rather than drawn in a second colour, so the whole mark is one white mass
plus one red dot. The mouth slats are a *third* crossing, which is why they fill rather than
punch. The antenna and arms are a separate nonzero path, because the ball and the stem overlap on
purpose and even-odd would turn the overlap into a hole.

`resources/icon-mask.svg` is deliberately **less** detailed: Craft paints it as a flat silhouette at
~16px, where the slats, the cone, the lettering and the light are sub-pixel and only close the
face up. It also scales the mark into 2–98 of the viewBox, because the nav has already applied a
margin once.

Three copies exist and all three have to move together: `resources/icon.svg`,
`promos/assets/icon.svg`, and `justinholt/web/images/plugins/awesemo.svg` (followed by
`ddev craft index-assets/all`, or the page import relates nothing).

## Plugin Store promos

`promos/` renders the seven 1920×1080 marketing images for the Plugin Store listing:

```sh
./promos/build.sh          # all slides
./promos/build.sh "2 5"    # just those two
```

They live **in this repo**, not in a website repo — plugin marketing sites are pages inside the
justinholt.com install now, and the promos are a Plugin Store asset anyway.

Two things learned building the deck:

- **`.points li` is a flex container.** An inline `<span class="mono">` or `<em>` left loose in
  the text becomes a *sibling flex item* and picks up the 16px gap on both sides. Every point
  keeps its text in one `<span class="t">`.
- **The watermark is the head and antenna only.** The full robot's torso is a 56×37 slab with one
  small hole in it and reads as a hard-edged grey rectangle at watermark scale. Same trap as
  Abacus's frame bars.

## The marketing site

`justinholt.com/plugins/craft-awesemo`, a page inside that install — not a standalone project. The
procedure and its traps live in the **`plugin-marketing-site` skill** in that repo; invoke it
rather than working from memory.

`docs/*.md` is the source of truth for the site's documentation, synced by
`pluginsite/docs/sync craft-awesemo`. Front matter is required — a file without it is skipped,
which is how `docs/plan.md` stays off the site.

**Cross-document links in `docs/` must be absolute.** The site adds a trailing slash to every doc
URL, so a bare relative `](configuration)` resolves under the current page and 404s. Craft's
markdown gives headings no `id` either, so a `#fragment` link is dead too — name the section in
bold instead of linking to it.

## Testing

Pest on a real Craft 6 install over in-memory SQLite (`PluginTestCase`), inside the Craft 6
harness container:

```sh
E="docker exec -w /var/www/ports/craft-awesemo ddev-plugin-testing-craft6-web"
$E vendor/bin/pest                                   # 176 passed, 1 skipped (CKEditor not in this vendor)
$E vendor/bin/pint --test
$E vendor/bin/phpstan analyse --memory-limit=1G
~/Sites/plugin-testing-craft6/bin/port-check craft-awesemo
node --check resources/js/*.js resources/modules/*.js
```

The catalogue tests use the real CDN, as on 5.x. Live: the plugin is installed in the harness app
(path repo); `php artisan craft:mcp:serve --user=admin` for MCP, `vendor:publish --tag=awesemo
--force` after editing anything under `resources/js|css|modules`.

## Coding conventions

- `t('…', category: 'awesemo')` for user-facing strings; `lang/en/awesemo.php` lists them
- Business logic in services; controllers stay thin
- No jQuery, no `Craft.*` helpers in CP JS; POST with `X-XSRF-TOKEN` from the `XSRF-TOKEN` cookie
- Never mark plugin settings `required`
- An unknown icon costs an icon, never the page
