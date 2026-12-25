---
name: wdesignkit-abilities
description: >
  Complete guide to building with the WDesignKit MCP abilities (wdesignkit/,
  nexter-blocks/, nexter/) — find, import, push, and manage widgets,
  templates, kits, code snippets, and workspaces correctly on the first
  try. Invoke this BEFORE calling any
  wdesignkit/ or nexter-blocks/* ability. Grounded in the full live ability
  catalog and verified tool specs.
---

# WDesignKit Abilities Guide

The user wants a working widget/template/site — deliver that outcome. Work quietly; only surface things that change what the user should expect (which builder, which page, whether something gets replaced). Never narrate ability internals.

Unsure of an ability's fields? Pull its spec (`sprout-gateway-tool-spec`) before a one-shot or irreversible call. Call `wdesignkit/list-abilities` whenever an ability isn't covered here, its name is unclear, or the builder/action is ambiguous — it enumerates the live catalog so you never guess a name.

This guide covers the abilities the free WDesignKit plugin registers. Creating or editing widget code, signing in, licence activation, snippet save/import/download, one-call full-kit import, white label, rollback, and database removal are not part of it; the separate WDesignKit Pro add-on adds abilities for them. If `list-abilities` shows a `wdesignkit/` ability this guide does not mention, read its description and spec before calling it. If an ability named elsewhere is missing, it is not installed on this site — say so and do the step in wp-admin instead; never guess a substitute.

## 🔴 NEXTER BLOCKS — DEDICATED ABILITIES ONLY

Nexter blocks (`tpgb/*`) render from their saved block HTML, so every element must be created through its own `nexter-blocks/add-tpgb-*` ability — generic page tools (`assemble-page`, `patch-tree`, `html-to-builder`, `write-builder-content`, `place-*`) store attributes only, which is not enough for a Nexter block to display.

1. Add each element via `nexter-blocks/add-tpgb-*` (container, heading, button-core, post-content, post-image, post-title, switcher, tabs-tours, ...).
2. Nest by passing the container's returned `block_id` as the child's `parent_block_id` — parent first, children second.
3. Always finish with `nexter-blocks/verify-page`; rebuild any listed blocks with the matching `add-tpgb-*` ability.

Applies to edits too — route even a small tweak through `add-tpgb-*`, then `verify-page`.

## CORE RULES (apply to everything below)

- **Read before write.** Resolve names → ids/folders via the matching list/find/get ability first; never guess.
- **Login before cloud.** Push, save-template, workspaces, licences, pro downloads need cloud login — `get-login-status` when unsure.
- **`dry_run: true` before `confirm: true`** on any irreversible ability (`delete-widget`, `delete-workspace`, `delete-snippet`, `delete-snippet-everywhere`, `remove-template`, `replace-template`, `pull-widget`) whose target was matched by name rather than a locked-in id.
- **Search before creating** — avoid near-duplicates. Widget names are unique per builder (letters, numbers, spaces, hyphens, underscores; max 64 chars).
- **Verify with the real mechanism** (`widget-preview`, `nexter-blocks/verify-page`, a live render) before reporting done.
- **Confirm with the user before:** switching the active theme, `delete-template-builder`, or acting across an ambiguous workspace.
- **Clean up** scratch pages/imports created for your own verification.
- **A declined call is usually a safeguard** (duplicate widget_id, unknown category) — resolve the underlying question, don't route around it. Retry only transient failures, a bounded number of times.

## DISCOVERY & PREREQUISITES

- **`wdesignkit/categories`** (list/manage) — every widget and template save needs an existing category; `list-categories` first, `manage-categories` to add one before save-template is called.
- **`check-dependencies`** — gates widgets, pro presets, and pro code snippets alike. Run it before any create/import/download that targets a pro builder or pro asset, not just widgets.
- **`wdesignkit/list-abilities`** — the live catalog; use it to resolve an unfamiliar or ambiguous ability name instead of guessing. Narrow it instead of reading the whole catalog: `namespace` filters by the part before the `/`, `only_public: true` returns just the abilities exposed to external clients, `category: ""` widens to every category, and `fields: ["name","description"]` trims each entry so a discovery call stays cheap. Entries may also carry `required_capability` — an extra WordPress capability that ability needs beyond `manage_options`. If one comes back `ability_invalid_permissions`, the logged-in user lacks the capability; do not retry, report it.

## AUTH

Cloud abilities (push, save-template, workspaces, licences, pro downloads) all require a session.

- `get-login-status` — check first; returns state, email, token expiry, credits.
- Not logged in? Ask the user to sign in to WDesignKit in wp-admin, then check again. Never ask for, type, or store their password or licence key.

## WIDGETS

### Builder mapping

| User says | builder= |
|---|---|
| "Elementor" | `elementor` |
| "Gutenberg", "block editor", "core blocks" | `gutenberg_core` |
| "Nexter", "TPGB", "Nexter Blocks" | `gutenberg` — Nexter rule above governs all page work |
| "Bricks" | `bricks` — needs the Bricks theme active to display (see Themes) |

Never guess the builder — ask if ambiguous.

### Find → inspect → verify

1. `list-widgets` + `check-dependencies` (ask the user to install anything missing from wp-admin)
2. `get-widget` — read the real name, `widget_id`, folder and builder
3. `widget-preview` to verify (Elementor / Gutenberg / gutenberg_core; other builders: activation status + live render)

New widgets and code changes are made in the WDesignKit Widget Builder in wp-admin; send the user there for that. Returned `widget_id` = 8-char hash, never changes; use it with activate/deactivate, and `folder` with get.

### Activate / deactivate / delete

Activation abilities only flip load status — files untouched. Use `deactivate-widget` to "hide this for now" (`activate-widget` to bring it back); `delete-widget` (`confirm: true`, dry_run supported) moves files to a recoverable trash.

### Cloud: push / download / transfer

- `set-widget-thumbnail(builder, folder, image_id|image_url|image_base64)` — attach or replace the preview thumbnail for a local widget so `push-widget` can upload it.
- `push-widget(builder, folder, type)` — `"new"` first push, `"update"` once an `r_id` exists (push writes `r_id` back, which powers `check-widget-versions`). Thumbnail required before pushing.
- `pull-widget(r_id, builder, folder, confirm)` — re-download your own cloud widget copy over the local widget (inverse of push-widget). Guarded with `confirm: true` and `dry_run: true`.
- `check-widget-versions` — compares the local `r_id` against the marketplace record; run it before `push "update"` to confirm there actually is a newer cloud version, and after push to confirm the sync landed.
- `export-widget` → `.zip` → `import-widget(widget_data)` on another site. Import declines a duplicate `widget_id` — ask: new duplicate or update the existing one?
- `download-widget` (marketplace `w_uniq`) + `browse-widgets` for the public marketplace. Match the path to what the user has: a listing vs. an exported file.

## TEMPLATES

`find-template` / `list-templates` return ids accepted directly by update / replace / remove / import — resolve names through them first.

- `save-template(builder, data, post_id, name, type)` — builder is `elementor` | `gutenberg`; `data` is plain JSON / serialized markup, NOT base64. `post_id` captures `nxt-*` meta. `name` defaults to the post title — confirm it landed after saving. Check `find-template` for a near-duplicate first.
- **update-template** — in-place iteration (optional `post_id` refreshes meta). **replace-template** — wholesale swap with the overwrite safeguard (`confirm` + `dry_run`). **remove-template** — `confirm` + `dry_run`.
- **import-template(template_id, ...)** returns content — insertion is your job. `editor`, `with_dummy_data`, `custom_meta` (editor context only), `website_kit` / `api_type` for kits, `site_title` / `site_type` personalisation, `global_colors` / `global_typography` overrides. `ai-import-template` for AI-rewritten copy (+ `browse-template-images` for image slots).
- **download-preset** — single marketplace preset; pro presets need the matching pro plugin active (`check-dependencies` first).

**Marketplace suggestions — show, let the user pick, then import.** When the user asks for a design ("a pricing section", "an about page", "a restaurant website"), search the marketplace before building from scratch:
- Pages / sections → `find-marketplace-templates(search, type, builder, free_pro)`. Whole websites → `browse-kits(search, category, builder, free_pro)`, then `browse-kit-pages(template_id = kit id)` for the kit's pages.
- For a browse/list request without a requested cap, show every result returned on the current page and state the total matches and page count when available; do not silently reduce the returned list to 3–5. If there are more pages, say so and offer to continue or fetch the next page. Use 3–5 only when the user asks for recommendations or a shortlist. Format results as a clean vertical list, never a table or grid. Make the title the primary clickable preview link: render it as a level-3 Markdown heading linked to the returned `demo_url` (`### [Title](demo_url)`). Do not add a separate Live Preview row or duplicate preview icon/link. If `demo_url` is missing, render the title as an unlinked level-3 heading. Under it, show the concise description when present, then one compact metadata line with builder/type as applicable and free/pro status. Keep each result separated with consistent spacing or a subtle Markdown rule; keep links as separate interactive elements and never nest links. Retain returned public URLs for selection/import context, but do not use them as the preview target. Ask which one the user wants — never import before they choose.
- Search results (find-marketplace-templates, browse-kits) carry `match`: prefer title/category/tags/keywords hits; `some_words` results contain only some of the search words and `loose` ones none of them — if all are loose, say nothing matched. `other_plan_results` are matches from the other free/pro tier: show them separately with their real tier. `requires_license: true` means a Pro licence is needed; `plugin_license_ids` are licence products, not plugins to install.
- When `browse-kits` returns `other_plan_results`, show them separately from `results` and label the opposite plan from `filters.other_plan_free_pro`; never imply those kits satisfy the user's free/pro filter.
- Use only the ids and URLs these abilities return; never construct or guess them. A null `thumbnail` / `demo_url` / `public_url` means the cloud had none — leave it out.
- Import the chosen one: page/section → `import-template(template_id = its id, editor = its builder)` (needs login; pro needs licence + `check-dependencies`). Kit → import each page from `browse-kit-pages` (see below). A kit id is not an importable template id.
- `raw: true` is for backward compatibility only: find / browse-kit-pages add the cloud payload; browse-kits adds the legacy browse_kit kit list (its pre-results format).

**Full kit import:** find the kit with `browse-kits` → get the page list with `browse-kit-pages` → `get-template-plugins` and `check-dependencies` for what the kit needs (ask the user to install anything missing from wp-admin; never install plugins yourself) → import each page and insert its content (check payload shape before saving) → finish every page before reporting done → set homepage + site settings → verify each page renders. For a one-step import with plugins, themes and site settings, point the user to the Kit Import screen in wp-admin, where they choose which plugins to install.

## CODE SNIPPETS

Local snippets = `nxt-code-snippet` posts OR Nexter Pro file storage; `list-local-snippets` returns both with the `post_id` / `file_id` used by `get-snippet-info`.

- `browse-snippets` — marketplace listing. `get-snippet-kit` — snippets inside a bundle. `get-my-snippets` / `get-my-favourite-snippets` / `favourite-snippet` — the user's cloud library.
- Adding a snippet to the site is done from the WDesignKit snippet screen in wp-admin; every imported snippet starts switched off, and turning it on is the site owner's call in Nexter.
- `get-existing-snippet` — check the cloud library for a snippet before the user uploads a near-duplicate.
- `delete-snippet` — cloud copy only (`confirm: true`); the local post/file stays.
- `delete-snippet-everywhere(snippet_id|file_id|post_id|name, confirm: true)` — atomically deletes BOTH local storage (post/file) AND the cloud record in one call. Guarded with `confirm: true` and `dry_run: true`.

## THEME BUILDER (Nexter Extension)

`nexter/*-template-builder` abilities manage header / footer / singular / archive / 404 / hooks / section templates with display rules — site-wide or conditional template requests route here, not to page content. `delete-template-builder` is permanent — confirm an id from `list-templates-builder`, never a title guess.

## THEMES (Bricks vs. everything else)

Only the active theme's content displays. Make sure the right theme is active for the builder you're working in; confirm with the user before switching (it changes the whole site) and note the other theme's pages won't display until switched back.

## WORKSPACES

`create-workspace` / `update-workspace` / `get-workspace-data` / `manage-workspace-template|-widget|-snippet` (add / remove / copy / move) / `get-shared-with-me` / `delete-workspace`.

- Multiple workspaces → confirm the target before creating or moving anything.
- Cross-workspace copy = the `manage-workspace-*` copy operation, not a manual duplicate-then-push.
- `delete-workspace` removes only the container — contents are kept safe; deleting them too is separate per-item calls.

## ACCOUNT & LICENCES

- `get-login-status` — state, email, token expiry, credits.
- `licence-overview` (`refresh: true` for live credits) — check before a licence-gated action so you can tell the user what their plan covers. Signing in, activating or removing a licence, and signing out are done by the user in wp-admin.

## PLUGIN SETTINGS

- Toggles (`toggle-features-manager`, `toggle-widget-builders`, `toggle-design-templates`, `update-settings`): **only keys you pass change** — read the matching `get-*` first, touch only what was asked. Widgets missing everywhere? Check `get-widget-builders` — the builder toggle may simply be off.
