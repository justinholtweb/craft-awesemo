# Awesemo — Craft CMS 5 Plugin

## Project Overview

Awesemo is Font Awesome management for Craft CMS 5: one place chooses the version, every author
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

- **PHP 8.2+**, **Craft CMS 5.3+**, Yii2, Twig
- No build step anywhere: the CP scripts are plain files, and the CKEditor plugin is an ES module
  written against the `ckeditor5` import map.
- No runtime dependencies beyond Craft's own. `symfony/yaml` (categories) and
  `enshrined/svg-sanitize` (uploads) are both direct `craftcms/cms` requirements — verified, not
  assumed, and both guarded with `class_exists`.

## Architecture

### Namespace & package

- Namespace: `justinholtweb\awesemo`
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

### Rich text stores markup, not a reference tag

Unlike `[[project_craft_legs]]` and `[[craft-eye project]]`, there is no element and no ref tag:
an icon is small enough that the markup *is* the storage. Content survives the plugin being
removed and moves between editors untouched. `|awesemoIcons` upgrades that markup to SVG at render
time, which is what stops "switch to SVG mode" from orphaning everything already written.

## Traps found while building this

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

See also `[[craft-plugin-gotchas]]` in the shared memory for family-wide traps.

## Testing

No local PHP on this Mac. Everything runs inside the plugin-testing container:

```sh
docker exec -w /var/www/html ddev-plugin-testing-web php /var/www/craft-awesemo/tests/integration/checks.php   # 104 checks
docker exec ddev-plugin-testing-web bash -c 'find /var/www/craft-awesemo/src -name "*.php" -print0 | xargs -0 -n1 php -l'
node --check src/web/assets/**/dist/*.js   # the JS has no build step and no test runner
```

The checks are idempotent and self-cleaning: every custom icon is deleted on the way out and the
plugin settings are restored. They need the internet — the catalogue is built from the real CDN,
because a fixture would not have caught the shim or category files being somewhere else.

Front-end demo page: `/awesemo-test` in the harness (`tests/manual/awesemo-test.twig`), which
renders all three modes and deliberately includes a second copy of Font Awesome so the duplicate
stripper can be seen working.

`ddev exec php craft clear-caches/cp-resources` after editing anything under `web/assets/*/dist`,
or Craft keeps serving the published copy.

## Coding conventions

- `Craft::t('awesemo', '…')` for user-facing strings; `src/translations/en/awesemo.php` lists them
- Business logic in services; controllers stay thin
- Never nest a `<form>` in a CP template — post secondary actions with `Craft.sendActionRequest`
- Never mark plugin settings `required`
- An unknown icon costs an icon, never the page
