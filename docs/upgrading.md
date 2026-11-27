---
title: Upgrading to Craft 6
slug: upgrading
order: 45
summary: Moving a Craft 5 site with Awesemo onto Craft 6 and Awesemo 6 (beta).
---

Awesemo 6 is a native Craft 6 plugin for Craft 6 and PHP 8.5. Craft 6 and Awesemo 6 are in beta:
upgrade a copy of the site first.

## Before you start

On Craft 5, update to **Awesemo 5.2** and run its migration. Awesemo 6 upgrades from 5.2 and
nothing older, so its own migration only has to rename two classes.

## What carries over untouched

- **Stored icons.** Icon and Icons fields keep the same JSON, so every entry renders the same icon
  it did before.
- **Rich-text markup.** Icons in CKEditor and Redactor content are plain `<i>` and `<span>`
  markup. There is nothing to convert.
- **Settings**, from project config, and `config/awesemo.php`, which moves to
  `config/craft/awesemo.php` like every plugin's config file on Craft 6.
- **The catalogue, sprite and usage scan**, which are kept in the database. A new server restores
  them from there without downloading anything.
- **Custom icons**, in the same table.
- **GraphQL and MCP**: the same types, fields, arguments and tool names, so headless front ends and
  agents keep working.

## Upgrade

1. Upgrade the site to Craft 6, following Craft's own guide.
2. Require Awesemo 6:

   ```sh
   composer require justinholtweb/craft-awesemo:^6.0@beta
   php artisan craft:up
   ```

   The migration renames the Icon and Icons field classes in the `fields` table and in project
   config. Running it twice changes nothing.

3. Check the result:

   ```sh
   php artisan awesemo:health:check
   ```

## What changes

| On Craft 5 | On Craft 6 |
| --- | --- |
| `php craft awesemo/catalog/build` | `php artisan awesemo:catalog:build` (the old name still works as an alias) |
| `config/awesemo.php` | `config/craft/awesemo.php` |
| Twig only | Twig and Blade: `@awesemo`, `@awesemoIcons`, `<x-awesemo-icon>` |
| Rebuild the catalogue in your deploy | Also rebuilt weekly by Laravel's scheduler when stale |
| Catalogue builds and usage scans run in the request | They run as queued jobs, with an option to run now |
| Redactor button | No Redactor on Craft 6. Content it wrote still renders, and `\|awesemoIcons` still upgrades it |
| Drag to reorder icons in an Icons field | Up and down buttons |

On Craft 6 the CKEditor **Insert icon** button has to be added to each CKEditor field's toolbar in
the field's settings.

## Going back

The tables and stored values are the same on both lines, so a Craft 5 backup restores Awesemo 5.2
exactly as it was.
