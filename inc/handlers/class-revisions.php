<?php
/**
 * Post revision abilities.
 *
 * @package HLB\MCP
 */

namespace HLB\MCP\Handlers;

use HLB\MCP\Access;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * List and restore revisions.
 */
class Revisions {

	/**
	 * Revisions of a post, newest first.
	 *
	 * @param array $input { id, limit? }.
	 * @return array|WP_Error
	 */
	public static function list_revisions( array $input ) {
		$post = self::editable_post( isset( $input['id'] ) ? (int) $input['id'] : 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$limit     = isset( $input['limit'] ) ? max( 1, min( 50, (int) $input['limit'] ) ) : 10;
		$revisions = wp_get_post_revisions(
			$post->ID,
			[
				'posts_per_page' => $limit,
				'check_enabled'  => false,
			]
		);

		$items = [];
		foreach ( $revisions as $revision ) {
			$items[] = [
				'id'       => $revision->ID,
				'date'     => mysql_to_rfc3339( $revision->post_modified_gmt ),
				'author'   => get_the_author_meta( 'display_name', (int) $revision->post_author ),
				'title'    => $revision->post_title,
				'autosave' => wp_is_post_autosave( $revision ) ? true : false,
				'words'    => str_word_count( wp_strip_all_tags( $revision->post_content ) ),
			];
		}

		return [
			'post_id' => $post->ID,
			'items'   => $items,
			'count'   => count( $items ),
		];
	}

	/**
	 * Restore a revision. The current version stays in the history.
	 *
	 * @param array $input { revision_id }.
	 * @return array|WP_Error
	 */
	public static function restore_revision( array $input ) {
		$revision_id = isset( $input['revision_id'] ) ? (int) $input['revision_id'] : 0;
		$revision    = wp_get_post_revision( $revision_id );
		if ( ! $revision ) {
			return new WP_Error( 'hlb_mcp_not_found', __( 'Revision not found.', 'hlb-ability-registry-mcp' ), [ 'status' => 404 ] );
		}

		$post = self::editable_post( (int) $revision->post_parent );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$restored = wp_restore_post_revision( $revision->ID );
		if ( ! $restored ) {
			return new WP_Error( 'hlb_mcp_restore_failed', __( 'The revision could not be restored.', 'hlb-ability-registry-mcp' ), [ 'status' => 500 ] );
		}

		return [
			'post_id'     => $post->ID,
			'revision_id' => $revision->ID,
			'restored'    => true,
		];
	}

	/**
	 * A post the caller may edit, or an error.
	 *
	 * @param int $id Post ID.
	 * @return \WP_Post|WP_Error
	 */
	private static function editable_post( $id ) {
		$post = $id ? get_post( $id ) : null;
		if ( ! Access::post_allowed( $post ) ) {
			return new WP_Error( 'hlb_mcp_not_found', __( 'Post not found.', 'hlb-ability-registry-mcp' ), [ 'status' => 404 ] );
		}
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return new WP_Error( 'hlb_mcp_forbidden', __( 'You cannot edit this post.', 'hlb-ability-registry-mcp' ), [ 'status' => 403 ] );
		}
		return $post;
	}
}
