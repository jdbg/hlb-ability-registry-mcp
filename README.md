# HLB Ability Registry for MCP

[![Lint](https://github.com/jdbg/hlb-ability-registry-mcp/actions/workflows/lint.yml/badge.svg)](https://github.com/jdbg/hlb-ability-registry-mcp/actions/workflows/lint.yml)

A WordPress plugin that exposes a curated, admin-controlled set of WordPress **Abilities** to
the [WordPress MCP Adapter](https://wordpress.org/plugins/mcp-adapter/), so third-party tools and
AI agents can interact with your site over the Model Context Protocol (MCP). Multisite-ready and
network-activatable, with network-wide defaults each subsite can inherit or override.

- **Author:** [Jordan Hlebarov](https://jdbg.com/)
- **Source:** [github.com/jdbg/hlb-ability-registry-mcp](https://github.com/jdbg/hlb-ability-registry-mcp)
- **License:** GPL-2.0-or-later

### Try it without installing anything

[Open in WordPress Playground](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/jdbg/hlb-ability-registry-mcp/main/blueprints/demo.json) —
a disposable in-browser WordPress instance with this plugin and the MCP Adapter pre-installed and
activated.

## How it works

Three systems, wired together by this plugin:

1. **Abilities API** (WordPress core ≥ 7.1) defines *what the site can do*.
2. **MCP Adapter** projects selected abilities onto an MCP REST endpoint for external clients.
3. **This plugin** owns the ability registry, the settings UI, and a single resolver that decides
   which abilities are live — feeding both the Abilities registration and the MCP server tool list.

Read-only abilities are enabled by default; write and destructive abilities are off by default.
Every ability maps to a real WordPress capability, checked per request.

## Requirements

- WordPress **7.1+**
- PHP **8.2+**
- The [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) plugin, active (network-wide if this plugin is network-activated)

The adapter is declared with a `Requires Plugins: mcp-adapter` header, so WordPress refuses to
activate this plugin until the adapter is active and offers to install it from wordpress.org.
If the adapter still goes missing or fails to load (deleted from disk, broken install), the admin
notice explains why and offers an **Install MCP Adapter** or **Activate** button. Abilities keep
registering against core's Abilities API in that state; only the MCP endpoint is skipped, never a
fatal error.

## Installation

1. Copy the plugin folder to `wp-content/plugins/hlb-ability-registry-mcp` (the distributed files
   are `hlb-ability-registry-mcp.php`, `uninstall.php`, and `inc/` — no Composer dependencies are
   needed at runtime).
2. Install and activate the [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) first
   (`wp plugin install mcp-adapter --activate`, add `--activate-network` on multisite).
3. Activate this plugin (single site or **Network Activate** on multisite).
4. Configure which abilities are exposed under the settings page (see below).

## MCP endpoint & authentication

The plugin registers one MCP server per site:

| Context | Server name | Endpoint |
| --- | --- | --- |
| Single site / network main site | `hlb_{domain}` | `/wp-json/hlb_{domain}/mcp` |
| Multisite subsite | `hlb_{maindomain}_{subsiteslug}` | `/wp-json/hlb_{maindomain}_{subsiteslug}/mcp` |

For example `example.com` → `hlb_example_com`, and `example.com/site-a` → `hlb_example_com_site_a`.
The slug is filterable via `hlb_mcp_server_slug`.

Third-party agents authenticate as a WordPress user. The recommended path is **Application
Passwords** (WordPress core) over HTTP Basic auth; each ability is additionally gated by that
user's capabilities. See [`examples/.mcp.json`](examples/.mcp.json) for a ready-to-use client
config (Claude Code format) and [`examples/README.md`](examples/README.md) for setup steps.

### OAuth

Application Passwords work everywhere. For clients that sign in with OAuth (such as Claude's
custom connectors), install an OAuth server plugin. This plugin doesn't issue tokens itself; it
detects the OAuth server and adapts it to the MCP endpoint:

- The 401 challenge on the MCP route points to protected resource metadata for the endpoint
  itself, so the advertised `resource` matches the endpoint URL exactly (clients such as Claude
  require that).
- That metadata advertises header tokens only, and the MCP route refuses `?access_token=`.
- The audit log records the OAuth client as the connection.

Supported out of the box: [OAuth 2 for WordPress](https://github.com/WP-API/OAuth2) and
compatible forks. For Claude's custom connectors use a version with client ID metadata document
(CIMD) support, so Claude can register itself without a client secret. Needs pretty permalinks,
because the endpoint must have its own path.

Other OAuth servers can plug in by implementing `HLB\MCP\OAuth\Provider` and returning it from the
`hlb_mcp_oauth_provider` filter (return `null` to turn OAuth support off).

## Included abilities

Grouped by category. ✅ = enabled by default (read-only); ⬜ = off by default (write/destructive
or contains personal data).

| Category | Ability | Default |
| --- | --- | --- |
| Content — read | `hlb/get-post`, `hlb/list-posts`, `hlb/search-content`, `hlb/get-taxonomies` ✅ · `hlb/list-revisions`, `hlb/get-post-blocks` ⬜ | |
| Content — write | `hlb/create-post`, `hlb/update-post`, `hlb/set-post-status`, `hlb/delete-post`, `hlb/assign-terms`, `hlb/create-term`, `hlb/restore-revision`, `hlb/update-block`, `hlb/draft-in-site-style` (prompt) | ⬜ |
| Media | `hlb/list-media` ✅ · `hlb/upload-media`, `hlb/update-media` ⬜ | |
| Comments | `hlb/list-comments` ✅ · `hlb/moderate-comment` ⬜ | |
| Users | `hlb/get-current-user` ✅ · `hlb/list-users` ⬜ | |
| Menus | `hlb/list-menus`, `hlb/add-menu-item` (classic menus) | ⬜ |
| Templates *(block theme only)* | `hlb/list-templates`, `hlb/get-template` ✅ · `hlb/create-template`, `hlb/update-template`, `hlb/delete-template` ⬜ | |
| Patterns | `hlb/list-patterns`, `hlb/get-pattern`, `hlb/list-registered-patterns` ✅ · `hlb/create-pattern`, `hlb/update-pattern`, `hlb/delete-pattern` ⬜ | |
| Site & diagnostics | `hlb/get-site-info`, `hlb/get-active-theme`, `hlb/list-active-plugins` ✅ · `hlb/site-info-resource`, `hlb/site-style` (resources) ⬜ | |
| Network *(network mode only)* | `hlb/list-sites` | ✅ |
| WooCommerce *(when active)* | `hlb/wc-list-products` ✅ · `hlb/wc-get-order` ⬜ | |
| SEOPress *(when active)* | `hlb/seopress-get-meta` ✅ · `hlb/seopress-update-meta` ⬜ | |
| Gravity Forms *(when active)* | `hlb/gf-list-forms`, `hlb/gf-get-form` ✅ · `hlb/gf-list-entries`, `hlb/gf-get-entry`, `hlb/gf-update-entry-status`, `hlb/gf-add-entry-note`, `hlb/gf-delete-entry` ⬜ | |

Add your own via the `hlb_mcp_abilities` filter — see [Extending](#extending) below.

## Extending

Other plugins/mu-plugins can register additional abilities by filtering `hlb_mcp_abilities`.
Each entry uses the same shape as the built-in registry: a label/description, an existing
category id (categories themselves aren't filterable — reuse one from the table above), a
capability (or a list of capabilities, any one of which grants access), a `default` on/off state, `readonly`/`destructive`/`idempotent` annotations, a
`handler` callable, and a JSON Schema `input_schema`. Give your ability id its own prefix
(e.g. `acme/…`) so it can't collide with `hlb/…` ids.

```php
add_filter( 'hlb_mcp_abilities', function ( array $defs ) {
	$defs['acme/count-posts'] = [
		'label'        => __( 'Count posts', 'acme' ),
		'description'  => __( 'Return the number of published posts of a given type.', 'acme' ),
		'category'     => 'content-read', // must match a category id from Registry::categories().
		'capability'   => 'read',
		'default'      => true, // read-only abilities default on; write/destructive default off.
		'annotations'  => [
			'readonly'    => true,
			'destructive' => false,
			'idempotent'  => true,
		],
		'handler'      => 'acme_count_posts',
		'input_schema' => [
			'type'       => 'object',
			'properties' => [
				'post_type' => [ 'type' => 'string', 'default' => 'post' ],
			],
		],
	];

	return $defs;
} );

function acme_count_posts( array $input ) {
	$type   = isset( $input['post_type'] ) ? sanitize_key( $input['post_type'] ) : 'post';
	$counts = wp_count_posts( $type );

	if ( ! $counts ) {
		return new WP_Error( 'acme_invalid_post_type', __( 'Unknown post type.', 'acme' ), [ 'status' => 400 ] );
	}

	return [
		'post_type' => $type,
		'published' => (int) $counts->publish,
	];
}
```

The handler receives the request's `input` array and returns either a value (array/scalar) or a
`WP_Error`. Once registered, the ability shows up in the settings UI like any built-in one and is
gated by the same enabled-set resolver — nothing else to wire up.

## Editing a single block

`hlb/get-post-blocks` returns a post as a block tree where each block has a path: `2` is the third
top-level block, `2.0` its first inner block. `hlb/update-block` then replaces, inserts before or
after, or removes the block at a path with new block markup, so an agent can fix one paragraph
without resending the whole post. Pass `expected_name` (for example `core/paragraph`) and the edit
is refused if the post changed underneath it. Every edit is a normal post update, so it lands in
the revision history and `hlb/restore-revision` can undo it.

## Resources and prompts

Besides tools, the server can offer MCP resources and prompts. All three are off by default:

| Ability | MCP type | What it gives the client |
|---|---|---|
| `hlb/site-info-resource` | resource `site://info` | Site name, URL, language and timezone |
| `hlb/site-style` | resource `site://style` | Palette, gradients, fonts, font sizes, layout widths and main colours from theme.json |
| `hlb/draft-in-site-style` | prompt (`topic`, optional `post_type`) | A brief built from the site's voice and three recent posts, asking for a draft via the create post tool |

Abilities from core or other plugins that set `meta.mcp.type` to `resource` or `prompt` are offered
the same way. Connection limits apply to the lists and to reads, and resource reads and prompt
calls are recorded in the audit log.

## Abilities from core and other plugins

The settings screen has an **Other plugins & core** tab listing every ability registered on the
site by WordPress core (for example `core/content-query` and `core/settings-get` on WP 7.2) or by
other plugins. Tick one to add it to this plugin's MCP server. They are off by default and keep
their own permission checks; the audit log, connection limits, scopes and the rate limit apply to
them on this server. In network mode they act on the main site only, because they don't take the
`site` argument.

## Confirming destructive abilities

Destructive abilities (delete post, template or pattern, delete a Gravity Forms entry, moderate
comment when the action is spam or trash, and set post status to trash) don't run on the first call. The call returns
`confirmation_required`, a message describing what would happen, and a one-time `confirm` token
valid for five minutes. The agent checks with the user and repeats the call with the same
arguments plus `confirm`. The token is tied to the user, the connection, the ability and the exact
input, and it works once. This applies over MCP and the Abilities REST API. Held calls show as
"Awaiting confirmation" in the audit log.

Turn it off under **Tools → MCP Audit Log → Settings**, or per call with the
`hlb_mcp_requires_confirmation` filter. Abilities from core and other plugins aren't covered,
because this plugin doesn't run them.

## Connections

**Settings → MCP Connections** lists every Application Password on the site and, with an OAuth
server plugin, every approved OAuth client. Each can use all enabled abilities (the default) or
only a subset you tick. The limit applies to MCP and to the Abilities REST API alike, tools a
connection can't use are left out of its MCP tool list, and refused calls show as denied in the
audit log. It never grants more than the user's own capabilities.

**OAuth scopes.** When the OAuth server issues scoped tokens, the endpoint advertises
`mcp:read`, `mcp:write` and `mcp:destructive`, taken from each ability's annotations
(destructive covers write, write covers read). A call outside the token's scopes is refused with
`insufficient_scope`. Scopes are only advertised when the provider reports that it enforces
them, so clients never request scopes the server would reject. Change an ability's scope with
`hlb_mcp_ability_scope`.

## Audit log

Every MCP tool call and every direct `wp-abilities/v1/.../run` request for an enabled ability is
recorded under **Tools → MCP Audit Log**: time, user, connection (Application Password name,
WP-CLI or logged-in session), MCP client name, ability, result (success, denied, error, rate
limited), duration, IP and the site it acted on. Internal PHP calls are not recorded.

- **Input** is off by default because it can hold personal data. When on, keys that look like
  secrets are masked and input is cut at 4 KB. Outputs are never stored.
- **Retention** defaults to 90 days, purged daily by WP-Cron.
- **Rate limit** (off by default) caps MCP tool calls per connection per minute.
- **Privacy:** hooked into core's personal data export and erasure (erasure anonymizes the
  entries) and suggests privacy policy text.
- **Multisite:** one network-wide log. Each site's Tools screen shows its own entries; the
  settings and the all-sites view are under **Network Admin → Settings → MCP Audit Log**.

Hooks:

- `hlb_mcp_connection`: describe the current connection, e.g. an OAuth client
  (`type`, `id`, `label`).
- `hlb_mcp_expose_on_default_server`: return `true` to also let the MCP Adapter's default
  server run an ability. Off by default, so this plugin's server is the only MCP route and
  every call goes through its logging and limits.
- `hlb_mcp_audit_ip`: change the recorded IP, e.g. to trust a proxy header. Only
  `REMOTE_ADDR` is used by default.

## Multisite

- **Network defaults** are set on the Network Admin → Settings → *HLB Ability Registry for MCP*
  page.
- Each subsite has an **HLB Ability Registry for MCP** settings page with an *Override network
  defaults* toggle. When off, the subsite inherits the network defaults (shown read-only); when
  on, it uses its own selection.
- Uninstalling removes the network option and every per-site option.

### Two ways to reach subsites

By default the plugin registers **one MCP server per subsite** — to act on a subsite you connect
that subsite's own endpoint (`hlb_{maindomain}_{subsiteslug}`). Each server only ever touches its
own subsite.

Alternatively, enable **Network mode** (Network Admin → HLB Ability Registry for MCP):

- Connect **only the main site's endpoint** to your client — no per-subsite registration.
- Every enabled ability gains an optional `site` argument (blog ID, path slug, or domain); the
  handler runs against that subsite via `switch_to_blog()`. Omit `site` to act on the main site.
- A `hlb/list-sites` ability lets the agent discover subsites (id, slug, domain, name).
- Capabilities are still checked **on the target subsite**, so use a Super Admin credential.
  Adding a new client subsite then needs zero client-config changes — just say "…on `evrotrust`".

## Development

Coding standard: [`humanmade/coding-standards`](https://github.com/humanmade/coding-standards),
enforced by PHPCS. Composer is dev-only tooling.

```bash
composer install     # install PHPCS + the coding-standards ruleset
composer lint        # run phpcs (must pass clean)
composer lint:fix    # auto-fix with phpcbf
```

CI runs `composer lint` on every push to `main` and on pull requests
(`.github/workflows/lint.yml`).

See [`CLAUDE.md`](CLAUDE.md) for the architecture overview and the disposable-WordPress runtime
verification workflow. The plugin has been verified end-to-end on **WordPress 7.1**: both plugins
activate, abilities register and execute, the MCP server route is live, and toggling abilities in
settings changes the exposed tool set.

## Changelog

### 1.6.1

- Fix a fatal error in network mode: abilities whose input schema declares no properties (e.g.
  `hlb/get-current-user`) aborted `Abilities::register_abilities()` part-way through the loop,
  silently dropping every ability after them from the registry and the MCP tool list.
- Verified end-to-end on WordPress 7.1 (PHP 8.3): plugin + MCP Adapter activate cleanly,
  abilities register, an ability executes, unpublished content stays gated, the MCP server
  registers at `/wp-json/hlb_{site}/mcp`, and enabling/disabling abilities in settings changes
  the exposed tool set.
- Verified end-to-end on a subdirectory multisite (WP 7.1) with network mode on: `hlb/list-sites`
  discovers subsites, site-targeted reads/writes hit the right subsite with no leakage, and
  cross-site permission checks are enforced on the target subsite.

### 1.0.0

- Initial release.
- Network mode (multisite): a single main-site server can target any subsite via a `site`
  argument (`switch_to_blog()`), plus a `hlb/list-sites` ability for discovery. Opt-in from the
  network settings page; capabilities are enforced on the target subsite.
- Ability categories are registered with a description, as required by WP 6.9/7.x.

## Releasing

Releases are automatic:

1. In a PR, bump the version: the plugin header `Version`, plus `readme.txt` `Stable tag`, `package.json`, `block.json` and the version constant where the plugin has them. The release fails if any of them differ.
2. Merge the PR to `main`.

`.github/workflows/release.yml` then runs lint, builds the plugin, publishes it to wordpress.org, and creates the `vx.y.z` tag and GitHub release with the plugin zip attached. A failed run creates no tag, so the next push to `main` retries. To publish a tag this workflow created again, run the Release workflow by hand with that tag.

Work on short-lived branches (`feature/*`, `fix/*`, `chore/*`, `ci/*`) off `main`. Merged branches are deleted automatically.

