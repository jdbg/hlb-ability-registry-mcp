<?php
/**
 * Audit log storage and settings.
 *
 * @package HLB\MCP
 */

namespace HLB\MCP\Audit;

defined( 'ABSPATH' ) || exit;

/**
 * One network-wide table (base prefix) with a blog_id column, so calls that
 * network mode routes to a subsite land in the same place.
 */
class Store {

	const DB_VERSION  = '2';
	const DB_OPTION   = 'hlb_mcp_audit_db';
	const OPTION      = 'hlb_mcp_audit';
	const CRON_HOOK   = 'hlb_mcp_audit_purge';
	const INPUT_LIMIT = 4096;

	/**
	 * Column lengths, used to truncate untrusted values before insert.
	 *
	 * @var array<string, int>
	 */
	const LENGTHS = [
		'transport'        => 20,
		'connection_type'  => 20,
		'connection_id'    => 191,
		'connection_label' => 191,
		'client_name'      => 191,
		'ability'          => 191,
		'status'           => 10,
		'error_code'       => 64,
		'message'          => 255,
		'ip'               => 45,
	];

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->base_prefix . 'hlb_mcp_log';
	}

	/**
	 * Create or upgrade the table when the stored schema version is behind.
	 *
	 * @return void
	 */
	public static function maybe_install() {
		if ( get_site_option( self::DB_OPTION ) === self::DB_VERSION ) {
			return;
		}

		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$collate = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				logged_at datetime NOT NULL,
				blog_id bigint(20) unsigned NOT NULL DEFAULT 0,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				transport varchar(20) NOT NULL DEFAULT '',
				connection_type varchar(20) NOT NULL DEFAULT '',
				connection_id varchar(191) NOT NULL DEFAULT '',
				connection_label varchar(191) NOT NULL DEFAULT '',
				client_name varchar(191) NOT NULL DEFAULT '',
				ability varchar(191) NOT NULL DEFAULT '',
				status varchar(10) NOT NULL DEFAULT '',
				error_code varchar(64) NOT NULL DEFAULT '',
				message varchar(255) NOT NULL DEFAULT '',
				duration_ms int(10) unsigned NOT NULL DEFAULT 0,
				ip varchar(45) NOT NULL DEFAULT '',
				input longtext NULL,
				PRIMARY KEY  (id),
				KEY logged_at (logged_at),
				KEY blog_logged (blog_id,logged_at),
				KEY user_id (user_id)
			) {$collate};"
		);

		update_site_option( self::DB_OPTION, self::DB_VERSION );
	}

	/**
	 * Audit settings with defaults. Network-wide on multisite.
	 *
	 * @return array {
	 *     @type bool $enabled        Record calls.
	 *     @type bool $log_input      Store call input (may contain personal data).
	 *     @type int  $retention_days Days to keep entries.
	 *     @type int  $rate_limit     Tool calls per minute per connection, 0 = off.
	 *     @type bool $confirm_destructive Hold destructive calls for a confirming repeat.
	 * }
	 */
	public static function settings() {
		$stored = get_site_option( self::OPTION, [] );
		$stored = is_array( $stored ) ? $stored : [];

		return [
			'enabled'        => isset( $stored['enabled'] ) ? (bool) $stored['enabled'] : true,
			'log_input'      => ! empty( $stored['log_input'] ),
			'retention_days' => isset( $stored['retention_days'] ) ? max( 1, (int) $stored['retention_days'] ) : 90,
			'rate_limit'     => isset( $stored['rate_limit'] ) ? max( 0, (int) $stored['rate_limit'] ) : 0,
			'confirm_destructive' => isset( $stored['confirm_destructive'] ) ? (bool) $stored['confirm_destructive'] : true,
		];
	}

	/**
	 * Save settings.
	 *
	 * @param array $raw Unsanitized values.
	 * @return void
	 */
	public static function save_settings( array $raw ) {
		update_site_option(
			self::OPTION,
			[
				'enabled'        => ! empty( $raw['enabled'] ),
				'log_input'      => ! empty( $raw['log_input'] ),
				'retention_days' => min( 3650, max( 1, isset( $raw['retention_days'] ) ? (int) $raw['retention_days'] : 90 ) ),
				'rate_limit'     => min( 10000, max( 0, isset( $raw['rate_limit'] ) ? (int) $raw['rate_limit'] : 0 ) ),
				'confirm_destructive' => ! empty( $raw['confirm_destructive'] ),
			]
		);
	}

	/**
	 * Insert one entry.
	 *
	 * @param array $row Column values; missing columns use their defaults.
	 * @return void
	 */
	public static function insert( array $row ) {
		global $wpdb;

		foreach ( self::LENGTHS as $column => $length ) {
			if ( isset( $row[ $column ] ) ) {
				$row[ $column ] = mb_substr( wp_strip_all_tags( (string) $row[ $column ] ), 0, $length );
			}
		}

		$row['logged_at']   = gmdate( 'Y-m-d H:i:s' );
		$row['duration_ms'] = isset( $row['duration_ms'] ) ? max( 0, (int) round( $row['duration_ms'] ) ) : 0;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom log table.
		$wpdb->insert( self::table(), $row );
	}

	/**
	 * Encode call input for storage, with secret-looking keys masked.
	 *
	 * @param mixed $input Call input.
	 * @return string|null
	 */
	public static function encode_input( $input ) {
		if ( null === $input || [] === $input ) {
			return null;
		}

		$json = wp_json_encode( self::redact( $input ) );
		if ( ! is_string( $json ) ) {
			return null;
		}

		return strlen( $json ) > self::INPUT_LIMIT ? substr( $json, 0, self::INPUT_LIMIT ) . '…' : $json;
	}

	/**
	 * Mask values whose keys look like secrets.
	 *
	 * @param mixed $value Value to walk.
	 * @return mixed
	 */
	private static function redact( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		foreach ( $value as $key => $item ) {
			if ( is_string( $key ) && preg_match( '/(^|[_-])(pass(word)?|secret|token|api[_-]?key|auth(orization)?|confirm)([_-]|$)/i', $key ) ) {
				$value[ $key ] = '[redacted]';
			} else {
				$value[ $key ] = self::redact( $item );
			}
		}
		return $value;
	}

	/**
	 * Query entries.
	 *
	 * @param array $args {
	 *     @type int    $blog_id  Limit to one site, 0 for all.
	 *     @type string $status   Status filter.
	 *     @type string $search   Ability or connection label search.
	 *     @type int    $per_page Rows per page.
	 *     @type int    $page     1-based page.
	 * }
	 * @return array{items: array, total: int}
	 */
	public static function query( array $args ) {
		global $wpdb;

		$table = self::table();
		$where = [ 'id > %d' ];
		$vars  = [ 0 ];

		if ( ! empty( $args['blog_id'] ) ) {
			$where[] = 'blog_id = %d';
			$vars[]  = (int) $args['blog_id'];
		}
		if ( ! empty( $args['status'] ) ) {
			$where[] = 'status = %s';
			$vars[]  = (string) $args['status'];
		}
		if ( ! empty( $args['search'] ) ) {
			$like    = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
			$where[] = '(ability LIKE %s OR connection_label LIKE %s OR client_name LIKE %s)';
			array_push( $vars, $like, $like, $like );
		}

		$per_page = max( 1, (int) ( $args['per_page'] ?? 50 ) );
		$offset   = ( max( 1, (int) ( $args['page'] ?? 1 ) ) - 1 ) * $per_page;
		$sql      = implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- fixed table name; placeholders are built with $vars.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$sql}", $vars ) );
		$items = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE {$sql} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $vars, [ $per_page, $offset ] ) ),
			ARRAY_A
		);
		// phpcs:enable

		return [
			'items' => is_array( $items ) ? $items : [],
			'total' => $total,
		];
	}

	/**
	 * Entries for one user, for the personal data exporter.
	 *
	 * @param int $user_id User id.
	 * @param int $page    1-based page.
	 * @param int $number  Rows per page.
	 * @return array
	 */
	public static function for_user( $user_id, $page, $number ) {
		global $wpdb;
		$table = self::table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- table name is fixed.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d", $user_id, $number, ( $page - 1 ) * $number ), ARRAY_A );

		return is_array( $rows ) ? $rows : [];
	}

	/**
	 * Remove personal data from a user's entries, keeping the call record.
	 *
	 * @param int $user_id User id.
	 * @return int Rows changed.
	 */
	public static function anonymize_user( $user_id ) {
		global $wpdb;
		$table = self::table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- table name is fixed.
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET user_id = 0, ip = '', input = NULL, connection_label = '' WHERE user_id = %d", $user_id ) );
	}

	/**
	 * Delete entries older than the retention period, in batches.
	 *
	 * @return void
	 */
	public static function purge() {
		global $wpdb;

		$table  = self::table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - self::settings()['retention_days'] * DAY_IN_SECONDS );

		for ( $i = 0; $i < 20; $i++ ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- table name is fixed.
			$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE logged_at < %s LIMIT 5000", $cutoff ) );
			if ( ! $deleted || $deleted < 5000 ) {
				break;
			}
		}
	}
}
