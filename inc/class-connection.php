<?php
/**
 * Identifies the credential behind the current request.
 *
 * @package HLB\MCP
 */

namespace HLB\MCP;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves who is calling: an Application Password, WP-CLI, a logged-in
 * session, or whatever an OAuth integration reports through the filter.
 */
class Connection {

	/**
	 * Describe the current request's connection.
	 *
	 * @return array {
	 *     @type string $type  app_password, oauth, cli, session or anonymous.
	 *     @type string $id    Stable identifier within the type (e.g. the password UUID).
	 *     @type string $label Human-readable name.
	 * }
	 */
	public static function current() {
		$connection = [
			'type'  => 'anonymous',
			'id'    => '',
			'label' => '',
		];

		$user_id = get_current_user_id();

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			$connection = [
				'type'  => 'cli',
				'id'    => '',
				'label' => 'WP-CLI',
			];
		} elseif ( $user_id && function_exists( 'rest_get_authenticated_app_password' ) && rest_get_authenticated_app_password() ) {
			$uuid = (string) rest_get_authenticated_app_password();
			$item = \WP_Application_Passwords::get_user_application_password( $user_id, $uuid );

			$connection = [
				'type'  => 'app_password',
				'id'    => $uuid,
				'label' => is_array( $item ) && isset( $item['name'] ) ? (string) $item['name'] : '',
			];
		} elseif ( $user_id ) {
			$connection = [
				'type'  => 'session',
				'id'    => '',
				'label' => '',
			];
		}

		/**
		 * Filter the connection behind the current request.
		 *
		 * OAuth integrations set type `oauth`, the client id and the client name.
		 *
		 * @param array $connection Keys: type, id, label.
		 * @param int   $user_id    Current user id.
		 */
		$connection = apply_filters( 'hlb_mcp_connection', $connection, $user_id );

		return [
			'type'  => isset( $connection['type'] ) ? sanitize_key( $connection['type'] ) : 'anonymous',
			'id'    => isset( $connection['id'] ) ? (string) $connection['id'] : '',
			'label' => isset( $connection['label'] ) ? (string) $connection['label'] : '',
		];
	}

	/**
	 * A key unique to the connection, for counters and caches.
	 *
	 * @param array $connection Connection from current().
	 * @return string
	 */
	public static function key( array $connection ) {
		return md5( $connection['type'] . '|' . $connection['id'] . '|' . get_current_user_id() );
	}
}
