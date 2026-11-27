---
title: GraphQL
slug: graphql
order: 34
summary: Icon fields as objects, writing them with mutations, and looking icons up by name for a headless front end.
---

Awesemo's GraphQL is the same in Awesemo 6 (Craft 6) and Awesemo 5.2 (Craft 5).

## Icon fields

An Icon field is an `AwesemoIcon` object, and an Icons field is a list of them, in the author's
order. A front end wants one of three things from an icon, depending on how it draws, and all
three are there:

```graphql
{
  entries(section: "services") {
    ... on service_Entry {
      icon {
        name style family key label
        classes                      # fa-solid fa-user — you load the stylesheet yourself
        viewBox paths                # path data, for your own <svg> component
        svg(title: "Account")        # a finished <svg>
        html(mode: "svg", size: "lg") # exactly what {{ entry.icon }} renders
      }
    }
  }
}
```

| Field | What it is |
| --- | --- |
| `name`, `style`, `family`, `key` | `user`, `solid`, `classic`, `solid:user` |
| `label` | The human name from the catalogue, `User` |
| `custom`, `available` | Whether it's an uploaded icon, and whether the installed version has it in this style |
| `styles`, `categories` | Every style the icon comes in, and Font Awesome's categories for it |
| `classes` | The web-font classes for the installed version |
| `unicode`, `glyph` | The code point in hex (`f007`) and as a character |
| `options` | The size and other options the author set, as JSON |
| `viewBox`, `paths` | SVG path data: one path, or two for duotone |
| `svg(format:)` | A complete `<svg>`, or with `format: "inner"` just its contents |
| `html(mode:, size:, …)` | The icon rendered as a template would render it |

`svg` and `html` take `label`, `title` and `class`; `html` also takes `mode`, `size`,
`fixedWidth` and `animation`. The arguments are a fixed list on purpose: an API client can't add
attributes to the markup.

The expensive fields (`paths`, `svg`, `html`) only run when a query asks for them.

An icon is readable wherever its entry is. There is no separate scope for field values.

## Writing icons

Mutations take an `AwesemoIconInput`, or a list of them for an Icons field:

```graphql
mutation {
  save_services_service_Entry(
    id: 42
    icon: { name: "fa fa-thumbs-o-up" }
    badges: [{ name: "brands:github" }, { name: "star", options: "{\"size\":\"2x\"}" }]
  ) { id }
}
```

- `name` takes any spelling a template does, Font Awesome 4 and 5 names included, and the icon
  is stored resolved: `fa fa-thumbs-o-up` is saved as `regular:thumbs-up`.
- `style` and `family` are optional and override whatever `name` said.
- `options` is JSON. Only presentational options are kept: size, fixed width, animation, rotation,
  flip, pull, border, inverse, label, title, classes and a plain colour. Anything else is dropped,
  so a client can never store an attribute or an event handler.
- A name the catalogue doesn't have is refused, and the error names it. An Icons field also
  refuses more icons than its **Maximum icons** setting.

## Looking icons up

For icons that don't live in a field, such as a navigation config or a label driven by the CMS,
and for a front end that needs to know which Font Awesome to load:

```graphql
{
  awesemoIcon(icon: "fab fa-github") { key svg }
  awesemoIcons(search: "arrow", style: "solid", limit: 12) { name label html }
  awesemoDelivery { version mode cssUrls jsUrls spriteUrl }
}
```

- `awesemoIcon(icon:)` resolves one icon the way `awesemo()` does in a template. It returns null
  when nothing matches.
- `awesemoIcons(search:, style:, category:, limit:, offset:)` searches the installed version and
  the site's uploaded icons, ranked as the control panel picker ranks them. `limit` is 1–100.
- `awesemoDelivery` says which version is installed, the render mode, and the stylesheets or kit
  script a page has to load. A headless front end that reads this follows the CMS when someone
  changes the version, instead of hard-coding one.

These three need the **Look up and search icons** scope on the schema. Nothing they return is
private (it's Font Awesome's public metadata and the icons the site already shows), so the scope
is safe to give the public schema.
