<?php
/**
 * Site & diagnostics ability handlers.
 *
 * @package HLB\MCP
 */

namespace HLB\MCP\Handlers;

use HLB\MCP\Gatekeeper;
use HLB\MCP\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only site information.
 */
class Site {

	/**
	 * Whether the network site-listing ability is available on this request.
	 *
	 * Only on the main site of a multisite network with network mode enabled.
	 *
	 * @return bool
	 */
	public static function network_available() {
		if ( ! is_multisite() || ! is_main_site() ) {
			return false;
		}
		$config = get_site_option( Settings::NETWORK_OPTION, [] );
		return ! empty( $config['network_mode'] );
	}

	/**
	 * List the subsites in the network (network mode).
	 *
	 * @param array $input Ability input (unused).
	 * @return array|WP_Error
	 */
	public static function list_sites( array $input ) {
		if ( ! is_multisite() ) {
			return new WP_Error( 'hlb_mcp_unavailable', __( 'This is not a multisite network.', 'hlb-ability-registry-mcp' ), [ 'status' => 400 ] );
		}

		$items = [];
		foreach ( get_sites( [ 'number' => 500 ] ) as $blog ) {
			$id = (int) $blog->blog_id;

			// Gatekeeper's settings are per-blog, so tag with switch_to_blog()
			// rather than the main site's own token (or lack of one).
			switch_to_blog( $id );
			$url = Gatekeeper::link( get_home_url( $id ) );
			restore_current_blog();

			$items[] = [
				'blog_id' => $id,
				'name'    => get_blog_option( $id, 'blogname' ),
				'url'     => $url,
				'path'    => trim( $blog->path, '/' ),
				'domain'  => $blog->domain,
				'is_main' => (int) get_main_site_id() === $id,
			];
		}

		return [
			'sites' => $items,
			'count' => count( $items ),
		];
	}

	/**
	 * Basic site information.
	 *
	 * @param array $input Ability input (unused).
	 * @return array
	 */
	public static function get_site_info( array $input ) {
		$data = [
			'name'         => get_bloginfo( 'name' ),
			'description'  => get_bloginfo( 'description' ),
			'url'          => Gatekeeper::link( home_url() ),
			'language'     => get_bloginfo( 'language' ),
			'timezone'     => wp_timezone_string(),
			'is_multisite' => is_multisite(),
			'blog_id'      => get_current_blog_id(),
		];

		// Admin email (PII) and the exact WP version (vulnerability fingerprinting)
		// are only exposed to callers who can manage the site, even though this
		// ability's default capability is the much lower `read`.
		if ( current_user_can( 'manage_options' ) ) {
			$data['admin_email'] = get_bloginfo( 'admin_email' );
			$data['wp_version']  = get_bloginfo( 'version' );
		}

		return $data;
	}

	/**
	 * Active theme details.
	 *
	 * @param array $input Ability input (unused).
	 * @return array
	 */
	public static function get_active_theme( array $input ) {
		$theme = wp_get_theme();
		$data  = [
			'name'        => $theme->get( 'Name' ),
			'stylesheet'  => $theme->get_stylesheet(),
			'is_block_theme' => wp_is_block_theme(),
			'parent'      => $theme->parent() ? $theme->parent()->get_stylesheet() : null,
		];

		// The exact theme version (vulnerability fingerprinting) is only exposed to
		// callers who can manage the site, mirroring `get_site_info()` above, even
		// though this ability's default capability is the much lower `read`.
		if ( current_user_can( 'manage_options' ) ) {
			$data['version'] = $theme->get( 'Version' );
			$data['author']  = wp_strip_all_tags( (string) $theme->get( 'Author' ) );
		}

		return $data;
	}

	/**
	 * Active plugins with name and version.
	 *
	 * @param array $input Ability input (unused).
	 * @return array
	 */
	public static function list_active_plugins( array $input ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$all    = get_plugins();
		$active = (array) get_option( 'active_plugins', [] );

		if ( is_multisite() ) {
			$network = array_keys( (array) get_site_option( 'active_sitewide_plugins', [] ) );
			$active  = array_unique( array_merge( $active, $network ) );
		}

		$items = [];
		foreach ( $active as $file ) {
			if ( isset( $all[ $file ] ) ) {
				$items[] = [
					'name'    => $all[ $file ]['Name'],
					'version' => $all[ $file ]['Version'],
					'file'    => $file,
				];
			}
		}

		return [
			'items' => $items,
			'count' => count( $items ),
		];
	}

	/**
	 * Design tokens from theme.json: palette, gradients, fonts, sizes, layout
	 * and the main element colours.
	 *
	 * @param array $input Ability input (unused).
	 * @return array
	 */
	public static function site_style( array $input ) {
		$settings = wp_get_global_settings();
		$styles   = wp_get_global_styles();

		return [
			'name'          => get_bloginfo( 'name' ),
			'tagline'       => get_bloginfo( 'description' ),
			'block_theme'   => wp_is_block_theme(),
			'palette'       => self::presets( $settings['color']['palette'] ?? [], 'color' ),
			'gradients'     => self::presets( $settings['color']['gradients'] ?? [], 'gradient' ),
			'font_families' => self::presets( $settings['typography']['fontFamilies'] ?? [], 'fontFamily' ),
			'font_sizes'    => self::presets( $settings['typography']['fontSizes'] ?? [], 'size' ),
			'layout'        => [
				'content_size' => $settings['layout']['contentSize'] ?? null,
				'wide_size'    => $settings['layout']['wideSize'] ?? null,
			],
			'colors'        => [
				'text'       => $styles['color']['text'] ?? null,
				'background' => $styles['color']['background'] ?? null,
				'link'       => $styles['elements']['link']['color']['text'] ?? null,
				'heading'    => $styles['elements']['heading']['color']['text'] ?? null,
			],
			'typography'    => [
				'body'    => $styles['typography']['fontFamily'] ?? null,
				'heading' => $styles['elements']['heading']['typography']['fontFamily'] ?? null,
			],
		];
	}

	/**
	 * Flatten theme.json presets from the theme and user origins.
	 *
	 * @param array  $by_origin Presets keyed by origin.
	 * @param string $value_key Preset value key.
	 * @return array[] Each with slug, name, value.
	 */
	private static function presets( $by_origin, $value_key ) {
		$out = [];
		foreach ( [ 'theme', 'custom' ] as $origin ) {
			foreach ( (array) ( $by_origin[ $origin ] ?? [] ) as $preset ) {
				if ( ! is_array( $preset ) || empty( $preset['slug'] ) ) {
					continue;
				}
				$out[ $preset['slug'] ] = [
					'slug'  => (string) $preset['slug'],
					'name'  => (string) ( $preset['name'] ?? $preset['slug'] ),
					'value' => $preset[ $value_key ] ?? null,
				];
			}
		}
		return array_values( $out );
	}

	/**
	 * Prompt: draft a post that fits this site's voice and style.
	 *
	 * @param array $input { topic, post_type? }.
	 * @return array|WP_Error Prompt messages.
	 */
	public static function draft_prompt( array $input ) {
		$topic     = isset( $input['topic'] ) ? sanitize_text_field( (string) $input['topic'] ) : '';
		$post_type = isset( $input['post_type'] ) ? sanitize_key( (string) $input['post_type'] ) : 'post';
		if ( '' === $topic ) {
			return new WP_Error( 'hlb_mcp_invalid_input', __( 'A topic is required.', 'hlb-ability-registry-mcp' ), [ 'status' => 400 ] );
		}
		if ( ! \HLB\MCP\Access::post_type_allowed( $post_type ) ) {
			$post_type = 'post';
		}

		$examples = get_posts(
			[
				'post_type'        => $post_type,
				'post_status'      => 'publish',
				'posts_per_page'   => 3,
				'suppress_filters' => false,
			]
		);

		$lines   = [];
		$tagline = get_bloginfo( 'description' );
		$lines[] = sprintf( 'Write a new %1$s for "%2$s"%3$s about: %4$s', $post_type, get_bloginfo( 'name' ), '' !== $tagline ? ' (' . $tagline . ')' : '', $topic );
		$lines[] = sprintf( 'Write in %s.', get_bloginfo( 'language' ) );

		if ( $examples ) {
			$lines[] = '';
			$lines[] = 'Match the tone, length and structure of these recent posts:';
			foreach ( $examples as $example ) {
				$excerpt = wp_trim_words( wp_strip_all_tags( strip_shortcodes( $example->post_content ) ), 80 );
				$lines[] = sprintf( '- "%1$s": %2$s', get_the_title( $example ), $excerpt );
			}
		}

		$lines[] = '';
		$lines[] = 'Read the site style resource (site://style) and use only its palette colours and font sizes in any block markup.';
		$lines[] = 'Use core blocks. Save it as a draft with the create post tool (status "draft"), never publish, and return the draft link.';

		return [
			'description' => __( 'Draft content in this site\'s voice and style.', 'hlb-ability-registry-mcp' ),
			'messages'    => [
				[
					'role'    => 'user',
					'content' => [
						'type' => 'text',
						'text' => implode( "\n", $lines ),
					],
				],
			],
		];
	}
}
