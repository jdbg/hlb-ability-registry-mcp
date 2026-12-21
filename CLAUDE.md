# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

A WordPress plugin (**HLB Ability Registry for MCP**) that exposes a curated, admin-controlled set of
WordPress **Abilities** to the [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) so
third-party tools/agents can drive the site over MCP. Multisite-ready and network-activatable.
Requires WordPress 7.1+, PHP 8.2+, and the MCP Adapter plugin (`Requires Plugins: mcp-adapter`).

## Commands

There is **no PHPUnit suite**; quality is gated by coding-standards lint plus runtime
verification against a disposable WordPress.

```bash
composer install          # install dev tooling (coding-standards ruleset / PHPCS)
composer lint             # phpcs — MUST pass clean (0 errors/0 warnings) before committing
composer lint:fix         # phpcbf — auto-fix formatting (short arrays, spacing, docblocks)
vendor/bin/phpcs inc/class-registry.php   # lint a single file
```

- The plugin ships as `hlb-ability-registry-mcp.php` + `uninstall.php` + `inc/`. `vendor/` and
  `composer.lock` are git-ignored — Composer is dev-only tooling, never a runtime dependency.
- PHP syntax check: use `/opt/homebrew/bin/php -l <file>` (the shell's `php` alias may point at
  a stale MAMP path).

### Runtime verification (the only way to truly test this plugin)

The plugin's core wiring (hook timing, ability registration, MCP server creation) only exists
inside a real WordPress with the Abilities API **and** the MCP Adapter active. The
`@wp-playground/cli` boot fails in this environment, so use a **throwaway Docker WordPress**:

1. Spin up a disposable MariaDB + a named volume, download WP core on the host (wp-cli's
   extractor OOMs), copy it into the volume **mounted at `/var/www/html`** (a fresh volume
   mounted anywhere else is root-owned and copies fail), `wp config create` + `wp core install`.
2. Copy this plugin + the MCP Adapter (`wp plugin install mcp-adapter`) into `wp-content/plugins`, `wp plugin activate mcp-adapter` first, then this plugin.
3. Drive assertions with `wp eval-file` against a probe script that fires `init` +
   `rest_api_init`, then checks: abilities register (`wp_get_ability(...)` non-null), a
   default-off write ability stays unregistered, an ability `execute()`s, and
   `rest_get_server()->get_routes()` contains `/hlb_<host>/mcp`.
4. For the network-mode surface, `wp core multisite-convert` the same container, `wp site create`
   a subsite, network-activate both plugins, persist `network_mode` into the `hlb_mcp_network`
   site-option **in its own `wp` invocation** (abilities register during bootstrap, so an option
   written inside the probe lands too late), then assert on `site`-targeted reads/writes.

This exact flow (and a working probe) is what caught the WP 7.0 category bug and the network-mode
`stdClass` schema fatal below.

## Architecture

Three separate systems, wired together by this plugin:

- **Abilities API** (WP core) — `wp_register_ability()` on `wp_abilities_api_init` defines
  *what the site can do*.
- **MCP Adapter** — `create_server()` on `mcp_adapter_init` *projects* selected abilities onto
  an MCP REST endpoint.
- **This plugin** — owns the ability registry, the settings UI, and the enabled-set resolver.

### The single-resolver invariant (most important)

`Settings::enabled_ids()` is the **one** function that decides which abilities are live. It may
also hold ids of abilities registered by core or other plugins (`Settings::is_external_id()`):
`Abilities` skips those (they register themselves) and `Server` keeps them only if
`wp_has_ability()` is true when the server is created. The resolver can't check existence itself,
because it runs while abilities register. It is
called by **both** `Abilities` (which `wp_register_ability()`s each enabled id) **and** `Server`
(which passes the same ids to `create_server()`). Never compute the enabled set anywhere else —
if registration and the server tool list diverge, the adapter logs `ability '…' does not exist`
and exposes broken tools.

### Registry as source of truth

`inc/class-registry.php` is a declarative catalogue: one entry per ability (id, label,
description, category, capability, `default`, annotations, `input_schema`, `handler`, optional
`condition`). It drives the settings UI, the registration loop, and the server tool list.
Handlers (`inc/handlers/*`) are **thin adapters over core WP APIs** — no business logic. To add
an ability: add a registry entry + a handler method; everything else follows automatically.

Defaults policy: read-only abilities default **on**, write/destructive default **off**.
`condition` (e.g. WooCommerce active) gates whether an ability is even available on a site.

### Multisite settings model

- Network default: `hlb_mcp_network` site-option (`update_site_option`), also holds the
  `network_mode` flag.
- Per-site: `hlb_mcp_site` option with an `override` flag.
- Resolution: on multisite, a subsite inherits the network default unless `override` is set;
  single-site uses its own option. Always intersected with the currently-*available* registry
  ids, so a stale/renamed/inactive id can never be registered.
- `uninstall.php` must clear **both** the network option and every per-blog option row.

### Network mode (multisite)

Default model = **one MCP server per subsite**, each acting only on its own site. Optionally,
`network_mode` (network-admin toggle) makes the **main site's** server able to target any subsite:
`Abilities::build_args()` adds an optional `site` property to every ability's input schema (except
`hlb/list-sites`) and wraps both the permission and execute callbacks in
`switch_to_blog( resolve_blog_id( $input['site'] ) )` / `restore_current_blog()`. The
`hlb/list-sites` ability (available only in network mode on the main site) lets agents discover
subsites. Capability checks run **inside** the switched context, so a non-member/non-superadmin is
correctly denied on the target subsite. `Abilities::network_context()` gates all of this
(`is_multisite() && is_main_site() && Settings::is_network_mode()`); when off, the `site` arg and
`hlb/list-sites` do not exist.

### Server naming

`Settings::server_slug()` produces the MCP server id / REST namespace:
`hlb_{domain}` for single/main site, `hlb_{maindomain}_{subsiteslug}` for a subsite (main
network domain + subdomain-label-or-path). Endpoint: `/wp-json/{slug}/mcp`. Overridable via the
`hlb_mcp_server_slug` filter.

### Dependency handling

`inc/class-dependency.php` detects three states (active / installed-inactive / not-installed) and
shows an admin notice, but never installs anything automatically. The MCP Adapter is on
wordpress.org (slug `mcp-adapter`), so when it's not installed the notice links to core's
`plugin-install.php` screen for that listing (network admin when this plugin is network-active)
and core does the download. When installed-but-inactive, a one-click **Activate** button is
offered (a local `activate_plugin()` call); it network-activates when this plugin is
network-active. The plugin never fatals when the adapter is absent: abilities still register,
only the MCP server is skipped. The bootstrap declares `Requires Plugins: mcp-adapter`, so core
blocks activation until the adapter is active; the notice remains for a deleted or broken adapter.
Activate the adapter **before** this plugin (also in wp-cli and Playground blueprints).

### Class loading

Custom autoloader in the bootstrap file maps `HLB\MCP\Foo_Bar` → `inc/class-foo-bar.php` and
`HLB\MCP\Handlers\Content` → `inc/handlers/class-content.php`. By convention, the
bootstrap (`hlb-ability-registry-mcp.php`) is **not** namespaced; all namespaced classes live in `inc/`.

## Gotchas (learned from real runtime failures — don't reintroduce)

- **WP 7.x requires a `description` on ability categories.** `wp_register_ability_category()`
  silently fails without it, which cascades: every ability in that category bails with "category
  not registered" and the MCP server exposes zero working tools. Always pass `label` + `description`.
- **Never index into a schema's `properties` without casting to array first.**
  `Abilities::normalize_schema()` casts an *empty* `properties` array to `stdClass` so it
  serializes as `{}` not `[]`. In network mode `build_args()` then adds a `site` property — writing
  `$schema['properties']['site']` straight onto that stdClass is a fatal `Cannot use object of type
  stdClass as array`, which aborts `register_abilities()` mid-loop and silently drops every ability
  after the offending one (e.g. `hlb/get-current-user`) from both the registry and the MCP tool
  list. Cast with `(array)`, mutate, assign back.
- **Read handlers must do per-object capability checks.** A coarse `permission_callback` like
  `current_user_can('read')` does *not* gate unpublished content — `get_post()` returns drafts.
  Read handlers re-check (`read_post`, or force public statuses for non-editors) so a
  low-privilege caller can't read drafts/private posts by ID. `HLB\MCP\Access` holds the
  shared rules: `safe_status()` (never honour a non-public status for a caller who can't edit
  that post type — this was the wordpress.org review finding on `hlb/wc-list-products`) and
  `post_type_allowed()` / `post_allowed()` (abilities only address post types that are `public`
  or `show_in_rest`, so a coarse `read` can't reach a plugin's private CPT; opt in via the
  `hlb_mcp_allowed_post_types` filter). Any new handler that takes a `status` or a `post_type`
  from input, or resolves a post by id, must route through them.
- **Gravity Forms admins only get `gform_full_access`.** Without the Members plugin, GF grants
  administrators that one cap via `user_has_cap`, not `gravityforms_view_entries` etc. A
  registry `capability` may be an any-of array, so GF entries use
  `[ 'gform_full_access', 'gravityforms_<cap>' ]`; a plain GF cap string denies every admin.
  In network mode, `GravityForms::active_here()` re-checks activation on the switched blog
  because the GF classes stay loaded on subsites that lack its tables.
- **Hook timing:** abilities register on `wp_abilities_api_init` (fired lazily on first registry
  access after `init`); the server is created on `mcp_adapter_init`. The resolver is read at both
  points — abilities must be registered before the server resolves its tool ids.

## Coding standard

[`humanmade/coding-standards`](https://github.com/humanmade/coding-standards), enforced by `phpcs.xml.dist`: short array syntax
(`[]`), **no Yoda conditions**, tabs, full docblocks, `inc/` for namespaced code. Run
`composer lint` before every commit and keep it at zero.
