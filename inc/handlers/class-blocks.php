<?php
/**
 * Block-level content abilities.
 *
 * @package HLB\MCP
 */

namespace HLB\MCP\Handlers;

use HLB\MCP\Access;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Read a post as a block tree and change one block without resending the
 * whole post. Blocks are addressed by path: "2" is the third top-level
 * block, "2.0" its first inner block.
 */
class Blocks {

	/**
	 * A post's blocks with their paths.
	 *
	 * @param array $input { id }.
	 * @return array|WP_Error
	 */
	public static function get_post_blocks( array $input ) {
		$post = self::post( isset( $input['id'] ) ? (int) $input['id'] : 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		return [
			'id'       => $post->ID,
			'modified' => mysql_to_rfc3339( $post->post_modified_gmt ),
			'blocks'   => self::describe( parse_blocks( $post->post_content ), '' ),
		];
	}

	/**
	 * Replace, insert next to, or remove one block.
	 *
	 * @param array $input { id, path, operation, markup?, expected_name? }.
	 * @return array|WP_Error
	 */
	public static function update_block( array $input ) {
		$post = self::post( isset( $input['id'] ) ? (int) $input['id'] : 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$operation = isset( $input['operation'] ) ? (string) $input['operation'] : 'replace';
		$path      = self::parse_path( isset( $input['path'] ) ? (string) $input['path'] : '' );
		if ( null === $path ) {
			return new WP_Error( 'hlb_mcp_invalid_input', __( 'Invalid block path.', 'hlb-ability-registry-mcp' ), [ 'status' => 400 ] );
		}

		$incoming = [];
		if ( 'remove' !== $operation ) {
			$markup = isset( $input['markup'] ) ? wp_kses_post( (string) $input['markup'] ) : '';
			$incoming    = array_values(
				array_filter(
					parse_blocks( $markup ),
					static function ( $block ) {
						return null !== $block['blockName'];
					}
				)
			);
			if ( ! $incoming ) {
				return new WP_Error( 'hlb_mcp_invalid_input', __( 'The markup has no blocks.', 'hlb-ability-registry-mcp' ), [ 'status' => 400 ] );
			}
		}

		$blocks = parse_blocks( $post->post_content );
		$result = self::apply( $blocks, $path, $operation, $incoming, isset( $input['expected_name'] ) ? (string) $input['expected_name'] : '' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// Core unslashes on save; serialized attributes contain \u escapes.
		$saved = wp_update_post(
			wp_slash(
				[
					'ID'           => $post->ID,
					'post_content' => serialize_blocks( $result ),
				]
			),
			true
		);
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		return self::get_post_blocks( [ 'id' => $post->ID ] );
	}

	/**
	 * Apply an operation at a path.
	 *
	 * @param array  $blocks    Sibling blocks.
	 * @param int[]  $path      Remaining path.
	 * @param string $operation replace|insert_before|insert_after|remove.
	 * @param array  $incoming       Parsed replacement blocks.
	 * @param string $expected  Expected block name at the path, if given.
	 * @return array|WP_Error Updated siblings.
	 */
	private static function apply( array $blocks, array $path, $operation, array $incoming, $expected ) {
		$index = array_shift( $path );
		if ( ! isset( $blocks[ $index ] ) || null === $blocks[ $index ]['blockName'] ) {
			return new WP_Error( 'hlb_mcp_not_found', __( 'No block at that path.', 'hlb-ability-registry-mcp' ), [ 'status' => 404 ] );
		}

		if ( $path ) {
			$inner = self::apply( $blocks[ $index ]['innerBlocks'], $path, $operation, $incoming, $expected );
			if ( is_wp_error( $inner ) ) {
				return $inner;
			}
			$blocks[ $index ] = self::with_inner( $blocks[ $index ], $inner );
			return $blocks;
		}

		if ( '' !== $expected && $blocks[ $index ]['blockName'] !== $expected ) {
			return new WP_Error(
				'hlb_mcp_block_mismatch',
				/* translators: %s: block name. */
				sprintf( __( 'The block at that path is %s. Read the blocks again before editing.', 'hlb-ability-registry-mcp' ), $blocks[ $index ]['blockName'] ),
				[ 'status' => 409 ]
			);
		}

		switch ( $operation ) {
			case 'insert_before':
				array_splice( $blocks, $index, 0, $incoming );
				break;
			case 'insert_after':
				array_splice( $blocks, $index + 1, 0, $incoming );
				break;
			case 'remove':
				array_splice( $blocks, $index, 1 );
				break;
			default:
				array_splice( $blocks, $index, 1, $incoming );
		}

		return $blocks;
	}

	/**
	 * Swap a block's inner blocks, keeping its own markup around them.
	 *
	 * InnerContent holds the block's HTML with a null for each inner block;
	 * rebuild it so the nulls match the new count, keeping the wrapper
	 * before the first inner block and after the last.
	 *
	 * @param array $block Block.
	 * @param array $inner New inner blocks.
	 * @return array
	 */
	private static function with_inner( array $block, array $inner ) {
		$content = $block['innerContent'];
		$first   = array_search( null, $content, true );
		$last    = false === $first ? false : max( array_keys( $content, null, true ) );

		$before = false === $first ? $content : array_slice( $content, 0, $first );
		$after  = false === $last ? [] : array_slice( $content, $last + 1 );

		// Keep any separators between inner blocks (usually newlines).
		$glue = [];
		if ( false !== $first && $last > $first ) {
			$between = array_slice( $content, $first + 1, $last - $first - 1 );
			$glue    = array_values(
				array_filter(
					$between,
					static function ( $part ) {
						return null !== $part;
					}
				)
			);
		}
		$sep = $glue ? $glue[0] : '';

		$middle = [];
		foreach ( array_values( $inner ) as $i => $unused ) {
			if ( $i > 0 && '' !== $sep ) {
				$middle[] = $sep;
			}
			$middle[] = null;
		}

		$block['innerBlocks']  = array_values( $inner );
		$block['innerContent'] = array_merge( $before, $middle, $after );
		return $block;
	}

	/**
	 * Describe blocks for the agent: path, name, attributes and text.
	 *
	 * @param array  $blocks Parsed blocks.
	 * @param string $prefix Parent path.
	 * @return array[]
	 */
	private static function describe( array $blocks, $prefix ) {
		$out = [];
		foreach ( $blocks as $i => $block ) {
			if ( null === $block['blockName'] ) {
				continue;
			}
			$path = '' === $prefix ? (string) $i : $prefix . '.' . $i;
			$text = trim( wp_strip_all_tags( implode( '', array_filter( (array) $block['innerContent'], 'is_string' ) ) ) );
			$item = [
				'path'  => $path,
				'name'  => $block['blockName'],
				'attrs' => (object) $block['attrs'],
				'text'  => mb_substr( (string) preg_replace( '/\s+/', ' ', $text ), 0, 300 ),
			];
			if ( ! empty( $block['innerBlocks'] ) ) {
				$item['inner'] = self::describe( $block['innerBlocks'], $path );
			}
			$out[] = $item;
		}
		return $out;
	}

	/**
	 * Parse "2.0.1" into [2, 0, 1].
	 *
	 * @param string $path Dotted path.
	 * @return int[]|null
	 */
	private static function parse_path( $path ) {
		if ( ! preg_match( '/^\d+(\.\d+)*$/', $path ) ) {
			return null;
		}
		return array_map( 'intval', explode( '.', $path ) );
	}

	/**
	 * A post the caller may edit, or an error.
	 *
	 * @param int $id Post ID.
	 * @return \WP_Post|WP_Error
	 */
	private static function post( $id ) {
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
