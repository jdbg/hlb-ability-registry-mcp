<?php
/**
 * Two-step confirmation for destructive abilities.
 *
 * @package HLB\MCP
 */

namespace HLB\MCP;

use HLB\MCP\Audit\Store;

defined( 'ABSPATH' ) || exit;

/**
 * The first call to a destructive ability returns a preview and a one-time
 * token instead of running. Repeating the call with the same input plus
 * `confirm` set to that token runs it. Applies to MCP and REST alike.
 */
class Confirmation {

	const FIELD = 'confirm';
	const TTL   = 300;

	/**
	 * Whether the feature is on.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return Store::settings()['confirm_destructive'];
	}

	/**
	 * Whether any call to this ability may need confirmation, so its schema
	 * gets the `confirm` field.
	 *
	 * @param string $id  Ability id.
	 * @param array  $def Registry definition.
	 * @return bool
	 */
	public static function may_require( $id, array $def ) {
		return ! empty( $def['annotations']['destructive'] ) || 'hlb/set-post-status' === $id;
	}

	/**
	 * Whether this call needs confirmation.
	 *
	 * @param string $id    Ability id.
	 * @param array  $def   Registry definition.
	 * @param array  $input Call input.
	 * @return bool
	 */
	public static function required( $id, array $def, array $input ) {
		$needs = ! empty( $def['annotations']['destructive'] );

		// Approving a comment is harmless; only spam and trash need a second step.
		if ( 'hlb/moderate-comment' === $id ) {
			$needs = isset( $input['action'] ) && in_array( $input['action'], [ 'spam', 'trash' ], true );
		}
		if ( 'hlb/set-post-status' === $id ) {
			$needs = isset( $input['status'] ) && 'trash' === $input['status'];
		}

		/**
		 * Filter whether a call needs confirmation.
		 *
		 * @param bool   $needs Whether to ask.
		 * @param string $id    Ability id.
		 * @param array  $input Call input.
		 */
		return (bool) apply_filters( 'hlb_mcp_requires_confirmation', $needs, $id, $input );
	}

	/**
	 * Gate a call. Returns null to run it, or the preview / error to return.
	 *
	 * @param string $id    Ability id.
	 * @param array  $def   Registry definition.
	 * @param array  $input Call input, including any `confirm`.
	 * @return array|\WP_Error|null
	 */
	public static function gate( $id, array $def, array $input ) {
		if ( ! self::enabled() || ! self::required( $id, $def, $input ) ) {
			return null;
		}

		$token = isset( $input[ self::FIELD ] ) ? (string) $input[ self::FIELD ] : '';
		$key   = self::key( $id, $input );

		if ( '' !== $token ) {
			$stored = get_transient( $key );
			delete_transient( $key );
			if ( is_string( $stored ) && hash_equals( $stored, $token ) ) {
				return null;
			}
			return new \WP_Error(
				'hlb_mcp_confirmation_invalid',
				__( 'The confirmation token is invalid, used or expired, or the input changed. Call again without "confirm" to get a new one.', 'hlb-ability-registry-mcp' ),
				[ 'status' => 400 ]
			);
		}

		$token = wp_generate_password( 20, false );
		set_transient( $key, $token, self::TTL );

		/**
		 * Fires when a destructive call is held for confirmation.
		 *
		 * @param string $id    Ability id.
		 * @param array  $input Call input.
		 */
		do_action( 'hlb_mcp_confirmation_requested', $id, $input );

		$label   = isset( $def['label'] ) ? $def['label'] : $id;
		$summary = (string) wp_json_encode( self::strip( $input ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		/* translators: 1: ability label, 2: JSON input, 3: field name, 4: minutes. */
		$message = sprintf( __( 'Not done yet. "%1$s" with %2$s cannot be undone easily. Confirm with the user, then call again with the same arguments plus "%3$s" set to the token below. The token works once and expires in %4$d minutes.', 'hlb-ability-registry-mcp' ), $label, $summary, self::FIELD, (int) ( self::TTL / MINUTE_IN_SECONDS ) );

		return [
			'confirmation_required' => true,
			'message'               => $message,
			self::FIELD             => $token,
			'expires_in'            => self::TTL,
		];
	}

	/**
	 * Input without the confirmation field.
	 *
	 * @param array $input Call input.
	 * @return array
	 */
	public static function strip( array $input ) {
		unset( $input[ self::FIELD ] );
		return $input;
	}

	/**
	 * Schema property for the token.
	 *
	 * @return array
	 */
	public static function schema_property() {
		return [
			'type'        => 'string',
			'description' => __( 'Confirmation token. Only send it when a previous call returned one.', 'hlb-ability-registry-mcp' ),
		];
	}

	/**
	 * Transient key binding a token to user, connection, ability and input.
	 *
	 * @param string $id    Ability id.
	 * @param array  $input Call input.
	 * @return string
	 */
	private static function key( $id, array $input ) {
		$input = self::strip( $input );
		ksort( $input );

		return 'hlb_mcp_cf_' . md5( get_current_user_id() . '|' . Connection::key( Connection::current() ) . '|' . $id . '|' . wp_json_encode( $input ) );
	}
}
