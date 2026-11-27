---
title: MCP
slug: mcp
order: 36
summary: Awesemo's tools on Craft's MCP server, so an AI agent can find icons and put them in content the way an author does.
---

Craft has an MCP server that AI agents and assistants connect to. Awesemo adds its tools to it,
so an agent can find an icon, put it in a field or in rich text, and check the site's icons for
problems.

It needs **Craft 6**, or **Craft 5.12.1 or later** with Awesemo 5.2. On earlier Craft 5 versions
Awesemo registers nothing and works as before.

## Tools

| Tool | Who can use it | What it does |
| --- | --- | --- |
| `awesemo_icons_search` | Control panel users | Search the installed version and the uploaded icons, as the picker does |
| `awesemo_icon_get` | Control panel users | Resolve any spelling of an icon and return everything needed to use it |
| `awesemo_categories_list` | Control panel users | The categories and styles to filter a search by |
| `awesemo_status` | Users with access to Awesemo | The source, the installed version, the render mode and the catalogue |
| `awesemo_health_check` | Users with access to Awesemo | The Health screen's checks, with what to fix |
| `awesemo_usage_get` | Users with access to Awesemo | Which icons the site uses and where, from the last scan |
| `awesemo_usage_scan` | *Manage the catalogue* | Run a usage scan |
| `awesemo_catalog_build` | *Manage the catalogue* | Rebuild the catalogue from the source in settings |

The permissions are the control panel's. Looking icons up is what the field picker does, so any
control panel user can do it. The Icons, Usage and Health screens need access to Awesemo, and
building or scanning needs **Manage the catalogue**. A user only sees the tools they're allowed to
call.

`awesemo_catalog_build` only ever downloads from the source configured in settings. It never takes
a URL from the caller.

## Putting an icon in content

`awesemo_icon_get` takes any spelling (`user`, `solid:user`, `fa-solid fa-user`, `fab fa-github`,
or a retired name like `fa fa-thumbs-o-up`) and returns:

- `fieldValue`: `{name, style, family}`, the value to set on an Icon field through Craft's own
  `elements_update` tool. An Icons field takes a list of them.
- `richText`: the exact `<i>` markup the CKEditor icon button inserts. Content an agent writes is
  identical to content an author picked, so `|awesemoIcons` treats both the same way.
- `twig`, `classes`, the code point, the styles it comes in, and the icon rendered as HTML in
  whichever mode you ask for.

A name that matches nothing comes back with `found: false` and the closest names as
`suggestions`, so `usr` suggests `user`.

Awesemo also adds a line to the instructions Craft's MCP server sends every client when it
connects, telling the agent to work this way.

## Icon fields and Craft's element tools

Icon and Icons fields work with Craft's own `elements_*` tools:

- `elements_field_schema` describes an icon field as an object with `name`, `style`, `family` and
  `options`.
- `elements_get` returns each icon as an object with its key, label and classes, not the JSON
  string it's stored as.
- `elements_update` accepts any spelling, stores the resolved icon, and refuses one the
  catalogue doesn't have. Only presentational options are kept.

## Trying it locally

On Craft 6:

```sh
php artisan craft:mcp:serve --user=admin
```

> **Craft 5:** `php craft mcp/serve --user=admin`

Both run the server over stdio as that user, which is how a desktop MCP client connects. Ask the
agent for a "settings" icon and it calls `awesemo_icons_search`, then `awesemo_icon_get`.
