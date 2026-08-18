# Awesemo — plan

## What it is

Font Awesome management for Craft CMS 5, in the spirit of WordPress's *Better Font Awesome*: the
site owner chooses a version (or a kit) in one place, every author gets a searchable icon picker
wherever they write, and templates get one call that renders an icon properly.

Free. No editions, no licensing code.

## What "better" means here

The WordPress plugin's four good ideas, ported:

1. **One place decides the version.** CDN version (semver range or pin), a Font Awesome kit, or
   self-hosted files. Changing it changes every icon on the site.
2. **Nobody types class names.** A picker in the CP, in the Icon field, in CKEditor and in
   Redactor, all driven by the same catalogue.
3. **Duplicate Font Awesome is removed.** If a theme, another plugin or a hand-written `<link>`
   loads a second copy, Awesemo strips it from the response rather than letting two versions
   fight over the same class names.
4. **Old names keep working.** v4 and v5 names are resolved through Font Awesome's own shim data,
   so `fa fa-thumbs-o-up` renders as `fa-regular fa-thumbs-up` instead of as a blank square.

And four things it can do that a WordPress shortcode cannot:

5. **Inline SVG.** The same icon call renders as a web font `<i>`, an inline `<svg>`, or a
   `<use>` against a generated sprite — no CSS or font download in the last two.
6. **A subset sprite built from what the site actually uses**, from a scan of templates and
   content.
7. **A health screen.** Unknown icon names in content (typos, Pro icons on a free source), legacy
   names, a stale catalogue, a newer release, a second copy of Font Awesome — found, not guessed.
8. **Accessible output by default.** `aria-hidden` unless a label is given, `role="img"` when one
   is.

## Architecture

### The catalogue is the load-bearing part

Everything — search, the picker, name resolution, aliases, shims, SVG paths — reads one artifact
built by `services\Catalog` and cached under `storage/awesemo/`:

- `catalog-<key>.json` — every icon: label, styles, unicode, search terms, categories, aliases,
  plus the version's shim table. A few hundred KB; loaded through Craft's cache with a file
  mtime dependency, so it is decoded once per change and not once per request.
- `paths-<key>.json` — `style:name → [w, h, d]`. Only written when the source has metadata with
  path data. Megabytes, and never read on a normal request:
- `subset-<key>.json` — the icons this site has actually rendered as SVG. Read on every SVG
  render, written when it misses, so `paths-…` is touched once per new icon and never again.

`<key>` is a hash of the source config, so switching version or kit builds a new catalogue
instead of mutating the old one, and switching back is instant.

Sources, in order of what the build tries:

1. `metadata/icon-families.json` (FA6.4+/7) — families, styles, aliases, path data
2. `metadata/icons.json` (FA5/6) — same shape, one family
3. `css/all.css` — parsed for `.fa-name:before{content:"\fxxx"}`; names and unicode only, so the
   catalogue works but SVG mode is unavailable. This is the fallback that makes kits and
   self-hosted installs work at all.

### Rendering

`services\Renderer` is the only thing that turns an icon into markup, and it takes the same
`RenderOptions` from every caller — Twig, the field, the CP preview, the sprite builder. Three
modes:

- `webfont` — `<i class="fa-solid fa-user" aria-hidden="true"></i>`
- `svg` — `<svg viewBox="0 0 512 512" …><path d="…"/></svg>`
- `sprite` — `<svg><use href="/awesemo/sprite.svg#solid-user"></use></svg>`

Class names are version-aware: `fa fa-user` on 4.x, `fas fa-user` on 5.x, `fa-solid fa-user` on
6.x and 7.x, with `fa-sharp` / `fa-duotone` family prefixes where the source has them.

### Rich text

Editors insert plain, portable markup — `<i class="fa-solid fa-user" data-awesemo="solid:user">`
— not a reference tag. An icon is small enough that the markup *is* the storage, which means
content survives the plugin being removed, moves between CKEditor and Redactor untouched, and
renders with no server work.

`|awesemo` upgrades that markup to inline SVG at render time when a site prefers SVG mode, so
choosing SVG does not orphan everything an author already wrote.

### No element type

Deliberate. Icons have no per-icon settings worth versioning, no ownership, no URLs and no
revisions; an element would add a table, an index, permissions and a slug to something that is
two strings. Custom SVG uploads live in one plugin table with a CP screen.

## Screens

`Icons` (browse and search, copy any of four snippets) · `Custom icons` · `Usage` (every icon the
site references, and where) · `Health` · `Settings`.

## Console

`awesemo/catalog/build|info|search` · `awesemo/icons/usage` · `awesemo/icons/sprite` ·
`awesemo/health/check`.
