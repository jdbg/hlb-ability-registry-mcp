<?php
/**
 * Navigation menu abilities.
 *
 * @package HLB\MCP
 */

namespace HLB\MCP\Handlers;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Classic menus and block theme navigation.
 */
class Menus {

	/**
	 * Classic menus with locations and items, plus block navigation menus.
	 *
	 * @param array $input Ability input (unused).
	 * @return array
	 */
	public static function list_menus( array $input ) {
		$locations = get_nav_menu_locations();
		$menus     = [];

		foreach ( wp_get_nav_menus() as $menu ) {
			$items = [];
			foreach ( (array) wp_get_nav_menu_items( $menu->term_id ) as $item ) {
				$items[] = [
					'id'     => (int) $item->ID,
					'title'  => $item->title,
					'url'    => $item->url,
					'parent' => (int) $item->menu_item_parent,
					'order'  => (int) $item->menu_order,
					'type'   => $item->object,
				];
			}
			$menus[] = [
				'id'        => (int) $menu->term_id,
				'name'      => $menu->name,
				'locations' => array_keys( $locations, $menu->term_id, true ),
				'items'     => $items,
			];
		}

		$navigation = [];
		foreach ( get_posts(
			[
				'post_type'      => 'wp_navigation',
				'post_status'    => 'publish',
				'posts_per_page' => 20,
			]
		) as $nav ) {
			$links = [];
			self::collect_links( parse_blocks( $nav->post_content ), $links );
			$navigation[] = [
				'id'    => $nav->ID,
				'title' => $nav->post_title,
				'links' => $links,
			];
		}

		return [
			'menus'               => $menus,
			'available_locations' => get_registered_nav_menus(),
			'navigation'          => $navigation,
		];
	}

	/**
	 * Add an item to a classic menu.
	 *
	 * @param array $input { menu_id, title, url?, post_id?, parent? }.
	 * @return array|WP_Error
	 */
	public static function add_menu_item( array $input ) {
		$menu = wp_get_nav_menu_object( isset( $input['menu_id'] ) ? (int) $input['menu_id'] : 0 );
		if ( ! $menu ) {
			return new WP_Error( 'hlb_mcp_not_found', __( 'Menu not found.', 'hlb-ability-registry-mcp' ), [ 'status' => 404 ] );
		}

		$args = [
			'menu-item-title'     => isset( $input['title'] ) ? sanitize_text_field( (string) $input['title'] ) : '',
			'menu-item-status'    => 'publish',
			'menu-item-parent-id' => isset( $input['parent'] ) ? (int) $input['parent'] : 0,
		];

		if ( ! empty( $input['post_id'] ) ) {
			$post = get_post( (int) $input['post_id'] );
			if ( ! $post || 'publish' !== $post->post_status || ! is_post_type_viewable( $post->post_type ) ) {
				return new WP_Error( 'hlb_mcp_not_found', __( 'Post not found or not published.', 'hlb-ability-registry-mcp' ), [ 'status' => 404 ] );
			}
			$args += [
				'menu-item-type'      => 'post_type',
				'menu-item-object'    => $post->post_type,
				'menu-item-object-id' => $post->ID,
			];
		} elseif ( ! empty( $input['url'] ) ) {
			$args += [
				'menu-item-type' => 'custom',
				'menu-item-url'  => esc_url_raw( (string) $input['url'] ),
			];
		} else {
			return new WP_Error( 'hlb_mcp_invalid_input', __( 'Give a url or a post_id.', 'hlb-ability-registry-mcp' ), [ 'status' => 400 ] );
		}

		$item_id = wp_update_nav_menu_item( $menu->term_id, 0, $args );
		if ( is_wp_error( $item_id ) ) {
			return $item_id;
		}

		return [
			'menu_id' => (int) $menu->term_id,
			'item_id' => (int) $item_id,
		];
	}

	/**
	 * Collect link labels and URLs from navigation blocks.
	 *
	 * @param array $blocks Parsed blocks.
	 * @param array $links  Collected links.
	 * @return void
	 */
	private static function collect_links( array $blocks, array &$links ) {
		foreach ( $blocks as $block ) {
			if ( in_array( $block['blockName'], [ 'core/navigation-link', 'core/navigation-submenu' ], true ) ) {
				$links[] = [
					'label' => isset( $block['attrs']['label'] ) ? wp_strip_all_tags( $block['attrs']['label'] ) : '',
					'url'   => isset( $block['attrs']['url'] ) ? $block['attrs']['url'] : '',
				];
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				self::collect_links( $block['innerBlocks'], $links );
			}
		}
	}
}
