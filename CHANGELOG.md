# Release Notes for Awesemo

## 6.0.0-beta.1 — 2026-11-27

Awesemo for Craft 6: a native port, with no Yii adapter. Everything in 5.2.0 is here, with the same
MCP tool names, GraphQL types and stored field values.

### Added

- Blade: `@awesemo('solid:user', ['size' => 'lg'])`, `@awesemoIcons($html)` and
  `<x-awesemo-icon name="solid:user" size="lg" />`, alongside the Twig function and filter. The
  `awesemo` template variable works in both.
- Laravel's scheduler rebuilds a stale catalogue once a week (`awesemo:catalog:build --if-stale`),
  so patch releases of the version range in settings arrive on their own. Turn it off with
  **Refresh the catalogue on a schedule**.
- **Rebuild catalogue** and **Scan the site** run as queued jobs, with a “now, not in the
  background” option for sites without a queue runner.
- An `Events\CatalogBuilt` event after every successful build.
- The usage scan reads Blade templates too.

### Changed

- Needs Craft 6 and PHP 8.5. Console commands are Artisan commands (`php artisan
  awesemo:catalog:build`); the Craft 5 names still work as aliases.
- The field input is a Craft 6 control component; the picker is a native dialog. Icons in an Icons
  field are reordered with up and down buttons.
- The CKEditor button is registered as a CKEditor 6 package, and CKEditor's HTML sanitiser keeps
  `data-awesemo` and `aria-hidden` on icons (replacing the HTML Purifier configuration).
- Downloads go through Laravel's HTTP client, and the catalogue build lock is a cache lock.
- A new icon.

### Removed

- The Redactor integration. There is no Redactor for Craft 6; markup it wrote still renders, and
  `|awesemoIcons` still upgrades it.

### Upgrading

Upgrade to Awesemo 5.2 on Craft 5 first. On Craft 6, run the migrations: they rename the field
classes in `fields` and project config. Tables, stored values and settings are unchanged.

## 5.2.0 — 2026-11-27

### Added

- **MCP tools for Craft’s MCP server**, on Craft 5.12.1 and later: `awesemo_status`,
  `awesemo_icons_search`, `awesemo_icon_get`, `awesemo_categories_list`, `awesemo_health_check`,
  `awesemo_usage_get`, `awesemo_usage_scan` and `awesemo_catalog_build`. An agent can find an icon,
  resolve any spelling of one (Font Awesome 4 and 5 names included), and get back the exact markup
  the CKEditor button inserts and the value an Icon field stores. Looking icons up needs control
  panel access, as the field picker does. Status, health and usage need access to Awesemo, and
  building or scanning needs *Manage the catalogue*. On earlier Craft versions nothing is
  registered, so Awesemo still installs on 5.3 and later.
- **Icon and Icons fields work with Craft’s own `elements_*` MCP tools.** `elements_get` returns each
  icon as an object (`name`, `style`, `family`, `key`, `label`, `classes`) instead of a JSON string.
  `elements_field_schema` describes the input, and `elements_update` accepts any spelling and stores
  the resolved icon.
- **GraphQL mutations for Icon and Icons fields**, through a new `AwesemoIconInput` type: `name` in
  any spelling, an optional `style` and `family`, and `options` as JSON. A legacy name is resolved
  before it is stored, so `fa fa-thumbs-o-up` is saved as `regular:thumbs-up`.
- **GraphQL catalogue queries**: `awesemoIcon(icon:)` resolves one icon the way `awesemo()` does in a
  template; `awesemoIcons(search:, style:, category:, limit:, offset:)` searches like the picker; and
  `awesemoDelivery` returns the installed version, render mode, and the stylesheets or kit script a
  page has to load. They sit behind a new **Look up and search icons** schema scope. Nothing they
  return is private, so the scope can be given to the public schema.
- `styles` and `categories` on `AwesemoIcon`.
- **Sidebar label and icon settings**: a custom label, any icon from Craft’s icon picker, or a
  pasted SVG, which is sanitised every time it is drawn. Craft’s own Settings → Control Panel
  Navigation overrides still win.

### Changed

- Icon and Icons fields now refuse an icon the catalogue doesn’t have, and Icons fields refuse more
  icons than their **Maximum icons**. The picker already prevented both; GraphQL, MCP, imports and
  PHP did not. Only a changed value is checked, so an icon that a newer Font Awesome version
  dropped never blocks an unrelated edit. The Health screen still reports those.

### Fixed

- The Health screen’s “Nothing to report” now appears when every check passes. The usage check
  always reports an OK result of its own, which used to count as something to report.

### Security

- An icon’s stored options are now limited to presentational ones (size, fixed width, animation,
  rotation, flip, pull, border, inverse, label, title, classes and a plain colour), each checked,
  whenever a value is read or written. Before this, any other key in a field’s stored JSON was
  rendered as an HTML attribute, so a crafted value could carry an event handler. Rows saved before
  this release are cleaned when they are read. Attribute names passed from templates are also
  checked, and event handler attributes are dropped.

## 5.1.0 — 2026-10-09
### Added

- **The Icon and Icons fields are in GraphQL.** Each icon is an `AwesemoIcon` object with its name,
  style, family, key, label, web-font classes, code point, SVG viewBox and path data, a complete
  `<svg>` (or just its contents), and `html` — the same markup `{{ entry.icon }}` renders, with
  `mode`, `size`, `fixedWidth`, `animation`, `label`, `title` and `class` arguments. Before this
  both fields came back as a bare string, so a headless front end had nothing to draw with.

## 5.0.1 — 2026-09-30

### Fixed

- **The icon picker no longer empties on Craft Cloud** ([#1](https://github.com/justinholtweb/craft-awesemo/issues/1)).
  The catalogue, path data, sprite and usage scan are now also kept in the database, and a
  server that is missing one restores it from there. Before this, every new container started with
  no catalogue: the picker said to build one, legacy names stopped resolving, SVG mode fell back to
  the web font and the sprite route returned 404.
- If there is no catalogue anywhere, the first picker opened builds one instead of telling the
  author to go to the Icons screen.
- The icon list, versions and render endpoints now accept control-panel requests only. Forcing a
  fresh version list from jsDelivr now needs the *Manage the catalogue* permission.

### Upgrading

Run the migration. It copies whatever is in `storage/awesemo/` into the database. On a host
where that directory was already empty, the next build or the next picker opened fills it in.

## 5.0.0 — 2026-08-18

Initial release.

### Added

- **One source of truth for the version.** CDN (jsDelivr or cdnjs), a Font Awesome kit, a
  self-hosted package, or nothing at all when the site loads its own — chosen once, in settings.
- **An icon catalogue** built from Font Awesome's own metadata, with a stylesheet-parsing fallback
  so kits and hand-installed packages are searchable too.
- **The Icons screen**: search every icon in the installed version by name, label, search term or
  category, and copy the Twig, the HTML, the name or the code point.
- **Icon and Icons fields**, with the same picker.
- **CKEditor and Redactor integrations** that insert plain `<i class="fa-solid fa-user">` markup —
  no shortcode, no reference tag, nothing needed at render time.
- **Three render modes**: web font, inline SVG, or a `<use>` reference into a generated sprite,
  switchable site-wide from one setting.
- **`|awesemoIcons`**, which upgrades Font Awesome markup already written in rich text to whatever
  the site's render mode is now.
- **Duplicate removal**: other copies of Font Awesome are stripped from the response, so two
  versions never fight over the same class names.
- **Legacy name resolution** through Font Awesome's shim data — `fa fa-thumbs-o-up` renders as
  `fa-regular fa-thumbs-up` instead of a blank square.
- **Custom icons**: upload an SVG, use it exactly like a Font Awesome one.
- **A usage scan** across templates and element content, and a subset sprite built from it.
- **A health screen** covering unknown names, stale catalogues, unreachable sources, missing
  stylesheet subsets, duplicate copies and SVG mode without path data.
- **Console commands**: `awesemo/catalog/build|info|search|clear`, `awesemo/icons/usage|sprite`,
  `awesemo/health/check`.
