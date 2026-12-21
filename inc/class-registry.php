<?php
/**
 * Ability registry — the single source of truth for every ability this plugin can expose.
 *
 * Each entry drives three consumers: the settings UI, the Abilities API registration
 * loop, and the MCP server tool list. Handlers are thin adapters over core WP APIs.
 *
 * @package HLB\MCP
 */

namespace HLB\MCP;

use HLB\MCP\Handlers\Blocks;
use HLB\MCP\Handlers\Comments;
use HLB\MCP\Handlers\Content;
use HLB\MCP\Handlers\GravityForms;
use HLB\MCP\Handlers\Media;
use HLB\MCP\Handlers\Menus;
use HLB\MCP\Handlers\Patterns;
use HLB\MCP\Handlers\Revisions;
use HLB\MCP\Handlers\SEOPress;
use HLB\MCP\Handlers\Site;
use HLB\MCP\Handlers\Templates;
use HLB\MCP\Handlers\Users;
use HLB\MCP\Handlers\WooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * Declarative catalogue of abilities and their categories.
 */
class Registry {

	/**
	 * Cached ability definitions.
	 *
	 * @var array<string,array>|null
	 */
	private $abilities = null;

	/**
	 * Ability categories, keyed by id.
	 *
	 * @return array<string,string> id => label
	 */
	public function categories() {
		return [
			'content-read'  => __( 'Content — read', 'hlb-ability-registry-mcp' ),
			'content-write' => __( 'Content — write', 'hlb-ability-registry-mcp' ),
			'media'         => __( 'Media', 'hlb-ability-registry-mcp' ),
			'comments'      => __( 'Comments', 'hlb-ability-registry-mcp' ),
			'users'         => __( 'Users', 'hlb-ability-registry-mcp' ),
			'site-editor'   => __( 'Site Editor', 'hlb-ability-registry-mcp' ),
			'site'          => __( 'Site & diagnostics', 'hlb-ability-registry-mcp' ),
			'woocommerce'   => __( 'WooCommerce', 'hlb-ability-registry-mcp' ),
			'seopress'      => __( 'SEOPress', 'hlb-ability-registry-mcp' ),
			'gravityforms'  => __( 'Gravity Forms', 'hlb-ability-registry-mcp' ),
		];
	}

	/**
	 * All ability definitions, keyed by ability id.
	 *
	 * @return array<string,array>
	 */
	public function all() {
		if ( null !== $this->abilities ) {
			return $this->abilities;
		}

		$string  = [ 'type' => 'string' ];
		$integer = [ 'type' => 'integer' ];
		$boolean = [ 'type' => 'boolean' ];

		$defs = [

			/* ----------------------------------------------------------- Content: read */

			'hlb/get-post' => [
				'label'       => __( 'Get post', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Retrieve a single post or page by ID or slug.', 'hlb-ability-registry-mcp' ),
				'category'    => 'content-read',
				'capability'  => 'read',
				'default'     => true,
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ Content::class, 'get_post' ],
				'input_schema' => [
					'type'       => 'object',
					'properties' => [
						'id'        => $integer + [ 'description' => __( 'Post ID.', 'hlb-ability-registry-mcp' ) ],
						'slug'      => $string + [ 'description' => __( 'Post slug (used if ID omitted).', 'hlb-ability-registry-mcp' ) ],
						'post_type' => $string + [ 'default' => 'post' ],
					],
				],
			],

			'hlb/list-posts' => [
				'label'       => __( 'List posts', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Query posts by type, status, author, and date with pagination.', 'hlb-ability-registry-mcp' ),
				'category'    => 'content-read',
				'capability'  => 'read',
				'default'     => true,
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ Content::class, 'list_posts' ],
				'input_schema' => [
					'type'       => 'object',
					'properties' => [
						'post_type' => $string + [ 'default' => 'post' ],
						'status'    => $string + [ 'default' => 'publish' ],
						'author'    => $integer,
						'search'    => $string,
						'per_page'  => $integer + [
							'default' => 10,
							'minimum' => 1,
							'maximum' => 100,
						],
						'page'      => $integer + [
							'default' => 1,
							'minimum' => 1,
						],
					],
				],
			],

			'hlb/search-content' => [
				'label'       => __( 'Search content', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Full-text search across public post types.', 'hlb-ability-registry-mcp' ),
				'category'    => 'content-read',
				'capability'  => 'read',
				'default'     => true,
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ Content::class, 'search_content' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'query' ],
					'properties' => [
						'query'    => $string + [ 'description' => __( 'Search terms.', 'hlb-ability-registry-mcp' ) ],
						'per_page' => $integer + [
							'default' => 10,
							'minimum' => 1,
							'maximum' => 100,
						],
						'page'     => $integer + [
							'default' => 1,
							'minimum' => 1,
						],
					],
				],
			],

			'hlb/get-taxonomies' => [
				'label'       => __( 'Get taxonomies & terms', 'hlb-ability-registry-mcp' ),
				'description' => __( 'List categories, tags, and custom taxonomy terms.', 'hlb-ability-registry-mcp' ),
				'category'    => 'content-read',
				'capability'  => 'read',
				'default'     => true,
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ Content::class, 'get_taxonomies' ],
				'input_schema' => [
					'type'       => 'object',
					'properties' => [
						'taxonomy' => $string + [ 'description' => __( 'Limit to a taxonomy (e.g. category, post_tag).', 'hlb-ability-registry-mcp' ) ],
					],
				],
			],

			/* ---------------------------------------------------------- Content: write */

			'hlb/list-revisions' => [
				'label'       => __( 'List revisions', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Revisions of a post, newest first, with author, date and word count.', 'hlb-ability-registry-mcp' ),
				'category'    => 'content-read',
				'capability'  => 'edit_posts',
				'default'     => false,
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ Revisions::class, 'list_revisions' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'id' ],
					'properties' => [
						'id' => $integer,
						'limit' => $integer + [
							'default' => 10,
							'minimum' => 1,
							'maximum' => 50,
						],
					],
				],
			],

			'hlb/get-post-blocks' => [
				'label'       => __( 'Get post blocks', 'hlb-ability-registry-mcp' ),
				'description' => __( 'A post as a tree of blocks with paths, names, attributes and text, for targeted edits.', 'hlb-ability-registry-mcp' ),
				'category'    => 'content-read',
				'capability'  => 'edit_posts',
				'default'     => false,
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ Blocks::class, 'get_post_blocks' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'id' ],
					'properties' => [
						'id' => $integer,
					],
				],
			],

			'hlb/create-post' => [
				'label'       => __( 'Create post', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Create a new post or page (draft by default).', 'hlb-ability-registry-mcp' ),
				'category'    => 'content-write',
				'capability'  => 'edit_posts',
				'default'     => false,
				'annotations' => [
					'readonly' => false,
					'destructive' => false,
					'idempotent' => false,
					'open_world' => false,
				],
				'handler'     => [ Content::class, 'create_post' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'title' ],
					'properties' => [
						'title'     => $string,
						'content'   => $string,
						'excerpt'   => $string,
						'status'    => $string + [
							'default' => 'draft',
							'enum' => [ 'draft', 'pending', 'publish', 'private' ],
						],
						'post_type' => $string + [ 'default' => 'post' ],
					],
				],
			],

			'hlb/update-post' => [
				'label'       => __( 'Update post', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Update the title, content, excerpt, or status of an existing post.', 'hlb-ability-registry-mcp' ),
				'category'    => 'content-write',
				'capability'  => 'edit_posts',
				'default'     => false,
				'annotations' => [
					'readonly' => false,
					'destructive' => false,
					'idempotent' => false,
					'open_world' => false,
				],
				'handler'     => [ Content::class, 'update_post' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'id' ],
					'properties' => [
						'id'      => $integer,
						'title'   => $string,
						'content' => $string,
						'excerpt' => $string,
						'status'  => $string + [ 'enum' => [ 'draft', 'pending', 'publish', 'private' ] ],
					],
				],
			],

			'hlb/restore-revision' => [
				'label'       => __( 'Restore revision', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Restore a post to an earlier revision. The current version stays in the history.', 'hlb-ability-registry-mcp' ),
				'category'    => 'content-write',
				'capability'  => 'edit_posts',
				'default'     => false,
				'annotations' => [
					'readonly' => false,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ Revisions::class, 'restore_revision' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'revision_id' ],
					'properties' => [
						'revision_id' => $integer,
					],
				],
			],

			'hlb/update-block' => [
				'label'       => __( 'Update block', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Replace, insert before or after, or remove one block by path, without resending the whole post.', 'hlb-ability-registry-mcp' ),
				'category'    => 'content-write',
				'capability'  => 'edit_posts',
				'default'     => false,
				'annotations' => [
					'readonly' => false,
					'destructive' => false,
					'idempotent' => false,
					'open_world' => false,
				],
				'handler'     => [ Blocks::class, 'update_block' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'id', 'path' ],
					'properties' => [
						'id' => $integer,
						'path' => $string + [ 'description' => __( 'Block path from get post blocks, e.g. 2 or 2.0.', 'hlb-ability-registry-mcp' ) ],
						'operation' => $string + [
							'enum' => [ 'replace', 'insert_before', 'insert_after', 'remove' ],
							'default' => 'replace',
						],
						'markup' => $string + [ 'description' => __( 'Serialized block markup. Not needed for remove.', 'hlb-ability-registry-mcp' ) ],
						'expected_name' => $string + [ 'description' => __( 'Block name you expect at the path, e.g. core/paragraph. The edit is refused if it differs.', 'hlb-ability-registry-mcp' ) ],
					],
				],
			],

			'hlb/set-post-status' => [
				'label'       => __( 'Set post status', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Transition a post between draft, pending, publish, private, or trash.', 'hlb-ability-registry-mcp' ),
				'category'    => 'content-write',
				'capability'  => 'edit_posts',
				'default'     => false,
				'annotations' => [
					'readonly' => false,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ Content::class, 'set_post_status' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'id', 'status' ],
					'properties' => [
						'id'     => $integer,
						'status' => $string + [ 'enum' => [ 'draft', 'pending', 'publish', 'private', 'trash' ] ],
					],
				],
			],

			'hlb/delete-post' => [
				'label'       => __( 'Delete post', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Trash a post, or permanently delete it when force is true.', 'hlb-ability-registry-mcp' ),
				'category'    => 'content-write',
				'capability'  => 'delete_posts',
				'default'     => false,
				'annotations' => [
					'readonly' => false,
					'destructive' => true,
					'idempotent' => false,
					'open_world' => false,
				],
				'handler'     => [ Content::class, 'delete_post' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'id' ],
					'properties' => [
						'id'    => $integer,
						'force' => $boolean + [
							'default' => false,
							'description' => __( 'Permanently delete instead of trashing.', 'hlb-ability-registry-mcp' ),
						],
					],
				],
			],

			'hlb/assign-terms' => [
				'label'       => __( 'Assign terms', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Set categories, tags, or custom terms on a post.', 'hlb-ability-registry-mcp' ),
				'category'    => 'content-write',
				'capability'  => 'edit_posts',
				'default'     => false,
				'annotations' => [
					'readonly' => false,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ Content::class, 'assign_terms' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'id', 'taxonomy', 'terms' ],
					'properties' => [
						'id'       => $integer,
						'taxonomy' => $string,
						'terms'    => [
							'type' => 'array',
							'items' => $string,
							'description' => __( 'Term slugs, names, or IDs.', 'hlb-ability-registry-mcp' ),
						],
						'append'   => $boolean + [ 'default' => false ],
					],
				],
			],

			'hlb/create-term' => [
				'label'       => __( 'Create term', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Create a category, tag, or custom taxonomy term.', 'hlb-ability-registry-mcp' ),
				'category'    => 'content-write',
				'capability'  => 'manage_categories',
				'default'     => false,
				'annotations' => [
					'readonly' => false,
					'destructive' => false,
					'idempotent' => false,
					'open_world' => false,
				],
				'handler'     => [ Content::class, 'create_term' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'taxonomy', 'name' ],
					'properties' => [
						'taxonomy'    => $string,
						'name'        => $string,
						'slug'        => $string,
						'description' => $string,
						'parent'      => $integer,
					],
				],
			],

			/* ------------------------------------------------------------------ Media */

			'hlb/list-media' => [
				'label'       => __( 'List media', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Query the media library with pagination.', 'hlb-ability-registry-mcp' ),
				'category'    => 'media',
				'capability'  => 'upload_files',
				'default'     => true,
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ Media::class, 'list_media' ],
				'input_schema' => [
					'type'       => 'object',
					'properties' => [
						'mime_type' => $string + [ 'description' => __( 'Filter by MIME type, e.g. image.', 'hlb-ability-registry-mcp' ) ],
						'per_page'  => $integer + [
							'default' => 10,
							'minimum' => 1,
							'maximum' => 100,
						],
						'page'      => $integer + [
							'default' => 1,
							'minimum' => 1,
						],
					],
				],
			],

			'hlb/update-media' => [
				'label'       => __( 'Update media details', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Set alt text, caption, title or description on a media item.', 'hlb-ability-registry-mcp' ),
				'category'    => 'media',
				'capability'  => 'upload_files',
				'default'     => false,
				'annotations' => [
					'readonly' => false,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ Media::class, 'update_media' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'id' ],
					'properties' => [
						'id' => $integer,
						'alt' => $string,
						'caption' => $string,
						'title' => $string,
						'description' => $string,
					],
				],
			],

			'hlb/upload-media' => [
				'label'       => __( 'Upload media', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Upload an image or file to the media library from a URL.', 'hlb-ability-registry-mcp' ),
				'category'    => 'media',
				'capability'  => 'upload_files',
				'default'     => false,
				'annotations' => [
					'readonly' => false,
					'destructive' => false,
					'idempotent' => false,
					'open_world' => true,
				],
				'handler'     => [ Media::class, 'upload_media' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'url' ],
					'properties' => [
						'url'     => $string + [
							'format' => 'uri',
							'description' => __( 'Source URL to sideload.', 'hlb-ability-registry-mcp' ),
						],
						'title'   => $string,
						'alt'     => $string,
						'post_id' => $integer + [ 'description' => __( 'Attach to this post.', 'hlb-ability-registry-mcp' ) ],
					],
				],
			],

			/* --------------------------------------------------------------- Comments */

			'hlb/list-comments' => [
				'label'       => __( 'List comments', 'hlb-ability-registry-mcp' ),
				'description' => __( 'List comments, optionally filtered by post or status.', 'hlb-ability-registry-mcp' ),
				'category'    => 'comments',
				'capability'  => 'moderate_comments',
				'default'     => true,
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ Comments::class, 'list_comments' ],
				'input_schema' => [
					'type'       => 'object',
					'properties' => [
						'post_id'  => $integer,
						'status'   => $string + [
							'default' => 'approve',
							'enum' => [ 'approve', 'hold', 'spam', 'trash', 'all' ],
						],
						'per_page' => $integer + [
							'default' => 10,
							'minimum' => 1,
							'maximum' => 100,
						],
						'page'     => $integer + [
							'default' => 1,
							'minimum' => 1,
						],
					],
				],
			],

			'hlb/moderate-comment' => [
				'label'       => __( 'Moderate comment', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Approve, unapprove, spam, or trash a comment.', 'hlb-ability-registry-mcp' ),
				'category'    => 'comments',
				'capability'  => 'moderate_comments',
				'default'     => false,
				'annotations' => [
					'readonly' => false,
					'destructive' => true,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ Comments::class, 'moderate_comment' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'id', 'action' ],
					'properties' => [
						'id'     => $integer,
						'action' => $string + [ 'enum' => [ 'approve', 'unapprove', 'spam', 'trash' ] ],
					],
				],
			],

			/* ------------------------------------------------------------------ Users */

			'hlb/get-current-user' => [
				'label'       => __( 'Get current user', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Identity and capabilities of the authenticated MCP caller.', 'hlb-ability-registry-mcp' ),
				'category'    => 'users',
				'capability'  => 'read',
				'default'     => true,
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ Users::class, 'get_current_user' ],
				'input_schema' => [
					'type' => 'object',
					'properties' => [],
				],
			],

			'hlb/list-users' => [
				'label'       => __( 'List users', 'hlb-ability-registry-mcp' ),
				'description' => __( 'List site users (contains personal data — off by default).', 'hlb-ability-registry-mcp' ),
				'category'    => 'users',
				'capability'  => 'list_users',
				'default'     => false,
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ Users::class, 'list_users' ],
				'input_schema' => [
					'type'       => 'object',
					'properties' => [
						'role'     => $string,
						'search'   => $string,
						'per_page' => $integer + [
							'default' => 10,
							'minimum' => 1,
							'maximum' => 100,
						],
						'page'     => $integer + [
							'default' => 1,
							'minimum' => 1,
						],
					],
				],
			],

			/* ------------------------------------------------------------ Site Editor */

			'hlb/list-menus' => [
				'label'       => __( 'List menus', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Classic menus with locations and items, and block theme navigation menus with their links.', 'hlb-ability-registry-mcp' ),
				'category'    => 'site-editor',
				'capability'  => 'edit_theme_options',
				'default'     => false,
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ Menus::class, 'list_menus' ],
				'input_schema' => [
					'type'       => 'object',
					'properties' => [],
				],
			],

			'hlb/add-menu-item' => [
				'label'       => __( 'Add menu item', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Add a link or a published post to a classic menu.', 'hlb-ability-registry-mcp' ),
				'category'    => 'site-editor',
				'capability'  => 'edit_theme_options',
				'default'     => false,
				'annotations' => [
					'readonly' => false,
					'destructive' => false,
					'idempotent' => false,
					'open_world' => false,
				],
				'handler'     => [ Menus::class, 'add_menu_item' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'menu_id' ],
					'properties' => [
						'menu_id' => $integer,
						'title' => $string,
						'url' => $string,
						'post_id' => $integer,
						'parent' => $integer + [ 'description' => __( 'Parent menu item ID for a submenu.', 'hlb-ability-registry-mcp' ) ],
					],
				],
			],

			'hlb/list-templates' => [
				'label'       => __( 'List templates', 'hlb-ability-registry-mcp' ),
				'description' => __( 'List block templates or template parts for the active theme.', 'hlb-ability-registry-mcp' ),
				'category'    => 'site-editor',
				'capability'  => 'edit_theme_options',
				'default'     => true,
				'condition'   => [ Templates::class, 'block_theme_active' ],
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ Templates::class, 'list_templates' ],
				'input_schema' => [
					'type'       => 'object',
					'properties' => [
						'template_type' => $string + [
							'default' => 'wp_template',
							'enum' => [ 'wp_template', 'wp_template_part' ],
						],
						'area'          => $string + [ 'description' => __( 'Filter template parts by area, e.g. header, footer.', 'hlb-ability-registry-mcp' ) ],
					],
				],
			],

			'hlb/get-template' => [
				'label'       => __( 'Get template', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Retrieve a single template or template part, including its block markup.', 'hlb-ability-registry-mcp' ),
				'category'    => 'site-editor',
				'capability'  => 'edit_theme_options',
				'default'     => true,
				'condition'   => [ Templates::class, 'block_theme_active' ],
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ Templates::class, 'get_template' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'id' ],
					'properties' => [
						'id'            => $string + [ 'description' => __( 'Template id, e.g. themeslug//slug.', 'hlb-ability-registry-mcp' ) ],
						'template_type' => $string + [
							'default' => 'wp_template',
							'enum' => [ 'wp_template', 'wp_template_part' ],
						],
					],
				],
			],

			'hlb/create-template' => [
				'label'       => __( 'Create template', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Create a new custom template or template part.', 'hlb-ability-registry-mcp' ),
				'category'    => 'site-editor',
				'capability'  => 'edit_theme_options',
				'default'     => false,
				'condition'   => [ Templates::class, 'block_theme_active' ],
				'annotations' => [
					'readonly' => false,
					'destructive' => false,
					'idempotent' => false,
					'open_world' => false,
				],
				'handler'     => [ Templates::class, 'create_template' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'slug' ],
					'properties' => [
						'slug'          => $string,
						'title'         => $string,
						'content'       => $string + [ 'description' => __( 'Block markup.', 'hlb-ability-registry-mcp' ) ],
						'description'   => $string,
						'template_type' => $string + [
							'default' => 'wp_template',
							'enum' => [ 'wp_template', 'wp_template_part' ],
						],
						'area'          => $string + [ 'description' => __( 'Template-part area, e.g. header, footer.', 'hlb-ability-registry-mcp' ) ],
					],
				],
			],

			'hlb/update-template' => [
				'label'       => __( 'Update template', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Update the title, content, or description of a template or template part.', 'hlb-ability-registry-mcp' ),
				'category'    => 'site-editor',
				'capability'  => 'edit_theme_options',
				'default'     => false,
				'condition'   => [ Templates::class, 'block_theme_active' ],
				'annotations' => [
					'readonly' => false,
					'destructive' => false,
					'idempotent' => false,
					'open_world' => false,
				],
				'handler'     => [ Templates::class, 'update_template' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'id' ],
					'properties' => [
						'id'            => $string + [ 'description' => __( 'Template id, e.g. themeslug//slug.', 'hlb-ability-registry-mcp' ) ],
						'template_type' => $string + [
							'default' => 'wp_template',
							'enum' => [ 'wp_template', 'wp_template_part' ],
						],
						'title'         => $string,
						'content'       => $string + [ 'description' => __( 'Block markup.', 'hlb-ability-registry-mcp' ) ],
						'description'   => $string,
					],
				],
			],

			'hlb/delete-template' => [
				'label'       => __( 'Delete template', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Delete a custom template, or revert a customized theme template back to its theme file.', 'hlb-ability-registry-mcp' ),
				'category'    => 'site-editor',
				'capability'  => 'edit_theme_options',
				'default'     => false,
				'condition'   => [ Templates::class, 'block_theme_active' ],
				'annotations' => [
					'readonly' => false,
					'destructive' => true,
					'idempotent' => false,
					'open_world' => false,
				],
				'handler'     => [ Templates::class, 'delete_template' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'id' ],
					'properties' => [
						'id'            => $string + [ 'description' => __( 'Template id, e.g. themeslug//slug.', 'hlb-ability-registry-mcp' ) ],
						'template_type' => $string + [
							'default' => 'wp_template',
							'enum' => [ 'wp_template', 'wp_template_part' ],
						],
					],
				],
			],

			'hlb/list-patterns' => [
				'label'       => __( 'List patterns', 'hlb-ability-registry-mcp' ),
				'description' => __( 'List user-created patterns (reusable blocks).', 'hlb-ability-registry-mcp' ),
				'category'    => 'site-editor',
				'capability'  => 'edit_posts',
				'default'     => true,
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ Patterns::class, 'list_patterns' ],
				'input_schema' => [
					'type'       => 'object',
					'properties' => [
						'search'   => $string,
						'category' => $string + [ 'description' => __( 'Filter by pattern category slug.', 'hlb-ability-registry-mcp' ) ],
						'per_page' => $integer + [
							'default' => 10,
							'minimum' => 1,
							'maximum' => 100,
						],
						'page'     => $integer + [
							'default' => 1,
							'minimum' => 1,
						],
					],
				],
			],

			'hlb/get-pattern' => [
				'label'       => __( 'Get pattern', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Retrieve a single user-created pattern, including its block markup.', 'hlb-ability-registry-mcp' ),
				'category'    => 'site-editor',
				'capability'  => 'edit_posts',
				'default'     => true,
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ Patterns::class, 'get_pattern' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'id' ],
					'properties' => [ 'id' => $integer ],
				],
			],

			'hlb/create-pattern' => [
				'label'       => __( 'Create pattern', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Create a new user pattern (reusable block).', 'hlb-ability-registry-mcp' ),
				'category'    => 'site-editor',
				'capability'  => 'edit_posts',
				'default'     => false,
				'annotations' => [
					'readonly' => false,
					'destructive' => false,
					'idempotent' => false,
					'open_world' => false,
				],
				'handler'     => [ Patterns::class, 'create_pattern' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'title', 'content' ],
					'properties' => [
						'title'    => $string,
						'content'  => $string + [ 'description' => __( 'Block markup.', 'hlb-ability-registry-mcp' ) ],
						'category' => $string + [ 'description' => __( 'Pattern category name or slug.', 'hlb-ability-registry-mcp' ) ],
						'synced'   => $boolean + [
							'default' => true,
							'description' => __( 'False creates an unsynced pattern (edits in one place do not propagate).', 'hlb-ability-registry-mcp' ),
						],
					],
				],
			],

			'hlb/update-pattern' => [
				'label'       => __( 'Update pattern', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Update the title, content, category, or sync status of a user pattern.', 'hlb-ability-registry-mcp' ),
				'category'    => 'site-editor',
				'capability'  => 'edit_posts',
				'default'     => false,
				'annotations' => [
					'readonly' => false,
					'destructive' => false,
					'idempotent' => false,
					'open_world' => false,
				],
				'handler'     => [ Patterns::class, 'update_pattern' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'id' ],
					'properties' => [
						'id'       => $integer,
						'title'    => $string,
						'content'  => $string + [ 'description' => __( 'Block markup.', 'hlb-ability-registry-mcp' ) ],
						'category' => $string + [ 'description' => __( 'Pattern category name or slug.', 'hlb-ability-registry-mcp' ) ],
						'synced'   => $boolean,
					],
				],
			],

			'hlb/delete-pattern' => [
				'label'       => __( 'Delete pattern', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Trash a user pattern, or permanently delete it when force is true.', 'hlb-ability-registry-mcp' ),
				'category'    => 'site-editor',
				'capability'  => 'edit_posts',
				'default'     => false,
				'annotations' => [
					'readonly' => false,
					'destructive' => true,
					'idempotent' => false,
					'open_world' => false,
				],
				'handler'     => [ Patterns::class, 'delete_pattern' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'id' ],
					'properties' => [
						'id'    => $integer,
						'force' => $boolean + [
							'default' => false,
							'description' => __( 'Permanently delete instead of trashing.', 'hlb-ability-registry-mcp' ),
						],
					],
				],
			],

			'hlb/list-registered-patterns' => [
				'label'       => __( 'List registered patterns', 'hlb-ability-registry-mcp' ),
				'description' => __( 'List code-registered theme/plugin block patterns (read-only; not user-editable posts).', 'hlb-ability-registry-mcp' ),
				'category'    => 'site-editor',
				'capability'  => 'edit_posts',
				'default'     => true,
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ Patterns::class, 'list_registered_patterns' ],
				'input_schema' => [
					'type'       => 'object',
					'properties' => [
						'category' => $string + [ 'description' => __( 'Filter by pattern category slug.', 'hlb-ability-registry-mcp' ) ],
					],
				],
			],

			/* ------------------------------------------------------ Site & diagnostics */

			'hlb/get-site-info' => [
				'label'       => __( 'Get site info', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Site name, URL, WordPress version, language, and timezone.', 'hlb-ability-registry-mcp' ),
				'category'    => 'site',
				'capability'  => 'read',
				'default'     => true,
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ Site::class, 'get_site_info' ],
				'input_schema' => [
					'type' => 'object',
					'properties' => [],
				],
			],

			'hlb/site-info-resource' => [
				'label'       => __( 'Site info (resource)', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Site name, URL, language and timezone as an MCP resource clients can attach as context.', 'hlb-ability-registry-mcp' ),
				'category'    => 'site',
				'capability'  => 'read',
				'default'     => false,
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ Site::class, 'get_site_info' ],
				'mcp'         => [
					'type' => 'resource',
					'uri' => 'site://info',
					'mimeType' => 'application/json',
				],
			],

			'hlb/site-style' => [
				'label'       => __( 'Site style guide (resource)', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Colour palette, fonts, font sizes and layout widths from theme.json, as an MCP resource.', 'hlb-ability-registry-mcp' ),
				'category'    => 'site',
				'capability'  => 'edit_posts',
				'default'     => false,
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ Site::class, 'site_style' ],
				'mcp'         => [
					'type' => 'resource',
					'uri' => 'site://style',
					'mimeType' => 'application/json',
				],
			],

			'hlb/draft-in-site-style' => [
				'label'       => __( 'Draft in site style (prompt)', 'hlb-ability-registry-mcp' ),
				'description' => __( 'MCP prompt that briefs the agent with the site\'s voice, recent posts and style, then asks for a draft.', 'hlb-ability-registry-mcp' ),
				'category'    => 'content-write',
				'capability'  => 'edit_posts',
				'default'     => false,
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ Site::class, 'draft_prompt' ],
				'mcp'         => [
					'type' => 'prompt',
				],
				'input_schema' => [
					'type' => 'object',
					'properties' => [
						'topic' => [
							'type' => 'string',
							'description' => __( 'What the draft is about.', 'hlb-ability-registry-mcp' ),
						],
						'post_type' => [
							'type' => 'string',
							'description' => __( 'Post type, default post.', 'hlb-ability-registry-mcp' ),
						],
					],
					'required' => [ 'topic' ],
				],
			],

			'hlb/get-active-theme' => [
				'label'       => __( 'Get active theme', 'hlb-ability-registry-mcp' ),
				'description' => __( 'The active theme, its version, and whether it is a block theme.', 'hlb-ability-registry-mcp' ),
				'category'    => 'site',
				'capability'  => 'read',
				'default'     => true,
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ Site::class, 'get_active_theme' ],
				'input_schema' => [
					'type' => 'object',
					'properties' => [],
				],
			],

			'hlb/list-active-plugins' => [
				'label'       => __( 'List active plugins', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Active plugins with name and version (admin diagnostics).', 'hlb-ability-registry-mcp' ),
				'category'    => 'site',
				'capability'  => 'activate_plugins',
				'default'     => true,
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ Site::class, 'list_active_plugins' ],
				'input_schema' => [
					'type' => 'object',
					'properties' => [],
				],
			],

			'hlb/list-sites' => [
				'label'       => __( 'List network sites', 'hlb-ability-registry-mcp' ),
				'description' => __( 'List the subsites in the multisite network so a `site` argument can target them (network mode).', 'hlb-ability-registry-mcp' ),
				'category'    => 'site',
				'capability'  => 'manage_sites',
				'default'     => true,
				'condition'   => [ Site::class, 'network_available' ],
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ Site::class, 'list_sites' ],
				'input_schema' => [
					'type' => 'object',
					'properties' => [],
				],
			],

			/* ------------------------------------------------------------ WooCommerce */

			'hlb/wc-list-products' => [
				'label'       => __( 'List products (WooCommerce)', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Query WooCommerce products with pagination.', 'hlb-ability-registry-mcp' ),
				'category'    => 'woocommerce',
				'capability'  => 'read',
				'default'     => true,
				'condition'   => [ WooCommerce::class, 'is_active' ],
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ WooCommerce::class, 'list_products' ],
				'input_schema' => [
					'type'       => 'object',
					'properties' => [
						'search'   => $string,
						'status'   => $string + [
							'default' => 'publish',
							'enum'    => [ 'publish', 'draft', 'pending', 'private', 'trash', 'any' ],
							'description' => __( 'Product status. Non-published statuses are only honoured for callers who can edit products.', 'hlb-ability-registry-mcp' ),
						],
						'per_page' => $integer + [
							'default' => 10,
							'minimum' => 1,
							'maximum' => 100,
						],
						'page'     => $integer + [
							'default' => 1,
							'minimum' => 1,
						],
					],
				],
			],

			'hlb/wc-get-order' => [
				'label'       => __( 'Get order (WooCommerce)', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Fetch a WooCommerce order by ID (contains personal data — off by default).', 'hlb-ability-registry-mcp' ),
				'category'    => 'woocommerce',
				'capability'  => 'edit_shop_orders',
				'default'     => false,
				'condition'   => [ WooCommerce::class, 'is_active' ],
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ WooCommerce::class, 'get_order' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'id' ],
					'properties' => [ 'id' => $integer ],
				],
			],

			/* -------------------------------------------------------------- SEOPress */

			'hlb/seopress-get-meta' => [
				'label'       => __( 'Get SEO meta (SEOPress)', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Retrieve a post\'s SEOPress title, description, robots, and social preview meta.', 'hlb-ability-registry-mcp' ),
				'category'    => 'seopress',
				'capability'  => 'read',
				'default'     => true,
				'condition'   => [ SEOPress::class, 'is_active' ],
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ SEOPress::class, 'get_meta' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'id' ],
					'properties' => [ 'id' => $integer + [ 'description' => __( 'Post ID.', 'hlb-ability-registry-mcp' ) ] ],
				],
			],

			'hlb/seopress-update-meta' => [
				'label'       => __( 'Update SEO meta (SEOPress)', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Update a post\'s SEOPress title, description, robots, and social preview meta.', 'hlb-ability-registry-mcp' ),
				'category'    => 'seopress',
				'capability'  => 'edit_posts',
				'default'     => false,
				'condition'   => [ SEOPress::class, 'is_active' ],
				'annotations' => [
					'readonly' => false,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ SEOPress::class, 'update_meta' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'id' ],
					'properties' => [
						'id'                  => $integer + [ 'description' => __( 'Post ID.', 'hlb-ability-registry-mcp' ) ],
						'title'               => $string + [ 'description' => __( 'SEO title (Titles & Metas tab).', 'hlb-ability-registry-mcp' ) ],
						'description'         => $string + [ 'description' => __( 'Meta description (Titles & Metas tab).', 'hlb-ability-registry-mcp' ) ],
						'canonical_url'       => $string + [
							'format' => 'uri',
							'description' => __( 'Custom canonical URL.', 'hlb-ability-registry-mcp' ),
						],
						'noindex'             => $boolean + [ 'description' => __( 'Exclude this post from search engine indexing.', 'hlb-ability-registry-mcp' ) ],
						'nofollow'            => $boolean + [ 'description' => __( 'Tell search engines not to follow links on this post.', 'hlb-ability-registry-mcp' ) ],
						'focus_keyword'       => $string + [ 'description' => __( 'Primary target keyword for content analysis.', 'hlb-ability-registry-mcp' ) ],
						'og_title'            => $string + [ 'description' => __( 'Facebook/Open Graph title.', 'hlb-ability-registry-mcp' ) ],
						'og_description'      => $string + [ 'description' => __( 'Facebook/Open Graph description.', 'hlb-ability-registry-mcp' ) ],
						'og_image_url'        => $string + [
							'format' => 'uri',
							'description' => __( 'Facebook/Open Graph image URL.', 'hlb-ability-registry-mcp' ),
						],
						'twitter_title'       => $string + [ 'description' => __( 'Twitter card title.', 'hlb-ability-registry-mcp' ) ],
						'twitter_description' => $string + [ 'description' => __( 'Twitter card description.', 'hlb-ability-registry-mcp' ) ],
						'twitter_image_url'   => $string + [
							'format' => 'uri',
							'description' => __( 'Twitter card image URL.', 'hlb-ability-registry-mcp' ),
						],
					],
				],
			],

			/* --------------------------------------------------------- Gravity Forms */

			'hlb/gf-list-forms' => [
				'label'       => __( 'List forms (Gravity Forms)', 'hlb-ability-registry-mcp' ),
				'description' => __( 'List Gravity Forms forms with their entry counts.', 'hlb-ability-registry-mcp' ),
				'category'    => 'gravityforms',
				'capability'  => [ 'gform_full_access', 'gravityforms_edit_forms' ],
				'default'     => true,
				'condition'   => [ GravityForms::class, 'is_active' ],
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ GravityForms::class, 'list_forms' ],
				'input_schema' => [
					'type'       => 'object',
					'properties' => [
						'active' => $string + [
							'default' => 'any',
							'enum'    => [ 'any', 'active', 'inactive' ],
						],
					],
				],
			],

			'hlb/gf-get-form' => [
				'label'       => __( 'Get form (Gravity Forms)', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Retrieve a form\'s fields, choices and inputs. Notifications, confirmations and feeds are not included.', 'hlb-ability-registry-mcp' ),
				'category'    => 'gravityforms',
				'capability'  => [ 'gform_full_access', 'gravityforms_edit_forms' ],
				'default'     => true,
				'condition'   => [ GravityForms::class, 'is_active' ],
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ GravityForms::class, 'get_form' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'id' ],
					'properties' => [ 'id' => $integer + [ 'description' => __( 'Form ID.', 'hlb-ability-registry-mcp' ) ] ],
				],
			],

			'hlb/gf-list-entries' => [
				'label'       => __( 'List entries (Gravity Forms)', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Query form entries with pagination (contains personal data, off by default).', 'hlb-ability-registry-mcp' ),
				'category'    => 'gravityforms',
				'capability'  => [ 'gform_full_access', 'gravityforms_view_entries' ],
				'default'     => false,
				'condition'   => [ GravityForms::class, 'is_active' ],
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ GravityForms::class, 'list_entries' ],
				'input_schema' => [
					'type'       => 'object',
					'properties' => [
						'form_id'    => $integer + [ 'description' => __( 'Limit to one form. Omit for all forms.', 'hlb-ability-registry-mcp' ) ],
						'status'     => $string + [
							'default' => 'active',
							'enum'    => [ 'active', 'spam', 'trash' ],
						],
						'search'     => $string + [ 'description' => __( 'Match any field value.', 'hlb-ability-registry-mcp' ) ],
						'start_date' => $string + [ 'description' => __( 'Earliest submission date (Y-m-d), site timezone.', 'hlb-ability-registry-mcp' ) ],
						'end_date'   => $string + [ 'description' => __( 'Latest submission date (Y-m-d), site timezone.', 'hlb-ability-registry-mcp' ) ],
						'per_page'   => $integer + [
							'default' => 20,
							'minimum' => 1,
							'maximum' => 100,
						],
						'page'       => $integer + [
							'default' => 1,
							'minimum' => 1,
						],
					],
				],
			],

			'hlb/gf-get-entry' => [
				'label'       => __( 'Get entry (Gravity Forms)', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Fetch a form entry by ID (contains personal data, off by default).', 'hlb-ability-registry-mcp' ),
				'category'    => 'gravityforms',
				'capability'  => [ 'gform_full_access', 'gravityforms_view_entries' ],
				'default'     => false,
				'condition'   => [ GravityForms::class, 'is_active' ],
				'annotations' => [
					'readonly' => true,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ GravityForms::class, 'get_entry' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'id' ],
					'properties' => [ 'id' => $integer + [ 'description' => __( 'Entry ID.', 'hlb-ability-registry-mcp' ) ] ],
				],
			],

			'hlb/gf-update-entry-status' => [
				'label'       => __( 'Update entry status (Gravity Forms)', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Mark an entry as spam, trash or active, or set its read and starred flags.', 'hlb-ability-registry-mcp' ),
				'category'    => 'gravityforms',
				'capability'  => [ 'gform_full_access', 'gravityforms_edit_entries' ],
				'default'     => false,
				'condition'   => [ GravityForms::class, 'is_active' ],
				'annotations' => [
					'readonly' => false,
					'destructive' => false,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ GravityForms::class, 'update_entry_status' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'id' ],
					'properties' => [
						'id'         => $integer + [ 'description' => __( 'Entry ID.', 'hlb-ability-registry-mcp' ) ],
						'status'     => $string + [ 'enum' => [ 'active', 'spam', 'trash' ] ],
						'is_read'    => $boolean,
						'is_starred' => $boolean,
					],
				],
			],

			'hlb/gf-add-entry-note' => [
				'label'       => __( 'Add entry note (Gravity Forms)', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Add a note to a form entry, authored by the current user.', 'hlb-ability-registry-mcp' ),
				'category'    => 'gravityforms',
				'capability'  => [ 'gform_full_access', 'gravityforms_edit_entry_notes' ],
				'default'     => false,
				'condition'   => [ GravityForms::class, 'is_active' ],
				'annotations' => [
					'readonly' => false,
					'destructive' => false,
					'idempotent' => false,
					'open_world' => false,
				],
				'handler'     => [ GravityForms::class, 'add_entry_note' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'id', 'note' ],
					'properties' => [
						'id'   => $integer + [ 'description' => __( 'Entry ID.', 'hlb-ability-registry-mcp' ) ],
						'note' => $string,
					],
				],
			],

			'hlb/gf-delete-entry' => [
				'label'       => __( 'Delete entry (Gravity Forms)', 'hlb-ability-registry-mcp' ),
				'description' => __( 'Permanently delete a form entry. Use the status ability to move it to trash instead.', 'hlb-ability-registry-mcp' ),
				'category'    => 'gravityforms',
				'capability'  => [ 'gform_full_access', 'gravityforms_delete_entries' ],
				'default'     => false,
				'condition'   => [ GravityForms::class, 'is_active' ],
				'annotations' => [
					'readonly' => false,
					'destructive' => true,
					'idempotent' => true,
					'open_world' => false,
				],
				'handler'     => [ GravityForms::class, 'delete_entry' ],
				'input_schema' => [
					'type'       => 'object',
					'required'   => [ 'id' ],
					'properties' => [ 'id' => $integer + [ 'description' => __( 'Entry ID.', 'hlb-ability-registry-mcp' ) ] ],
				],
			],
		];

		/**
		 * Filter the full ability catalogue before it is used.
		 *
		 * @param array<string,array> $defs Ability definitions keyed by id.
		 */
		$this->abilities = apply_filters( 'hlb_mcp_abilities', $defs );

		return $this->abilities;
	}

	/**
	 * Abilities registered by core or other plugins that this plugin can
	 * expose, shaped like registry entries for the settings screen. Only
	 * call after the abilities registry has initialised.
	 *
	 * @return array<string,array>
	 */
	public function external() {
		if ( ! function_exists( 'wp_get_abilities' ) ) {
			return [];
		}

		$own      = array_flip( $this->all_ids() );
		$external = [];
		foreach ( wp_get_abilities() as $ability ) {
			$name = $ability->get_name();
			if ( isset( $own[ $name ] ) || 0 === strpos( $name, 'mcp-adapter/' ) ) {
				continue;
			}
			$meta              = $ability->get_meta();
			$external[ $name ] = [
				'label'       => $ability->get_label(),
				'description' => $ability->get_description(),
				'category'    => 'external',
				'annotations' => isset( $meta['annotations'] ) ? (array) $meta['annotations'] : [],
			];
		}
		ksort( $external );
		return $external;
	}

	/**
	 * Abilities whose environment condition is satisfied on the current site.
	 *
	 * @return array<string,array>
	 */
	public function available() {
		return array_filter(
			$this->all(),
			static function ( $def ) {
				if ( empty( $def['condition'] ) ) {
					return true;
				}
				return (bool) call_user_func( $def['condition'] );
			}
		);
	}

	/**
	 * A single ability definition, or null.
	 *
	 * @param string $id Ability id.
	 * @return array|null
	 */
	public function get( $id ) {
		$all = $this->all();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/**
	 * Ability ids enabled by default (read-only set + anything flagged default true).
	 *
	 * @return string[]
	 */
	public function default_enabled_ids() {
		$ids = [];
		foreach ( $this->available() as $id => $def ) {
			if ( ! empty( $def['default'] ) ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/**
	 * All valid ability ids (unconditioned; used to sanitize saved input).
	 *
	 * @return string[]
	 */
	public function all_ids() {
		return array_keys( $this->all() );
	}
}
