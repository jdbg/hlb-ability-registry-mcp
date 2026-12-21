<?php
/**
 * Uninstall cleanup for HLB Ability Registry for MCP.
 *
 * Removes the network default option and every per-site option row, on both
 * single-site and multisite installs. Leaves no orphan data.
 *
 * @package HLB\MCP
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

const HLB_MCP_NETWORK_OPTION = 'hlb_mcp_network';
const HLB_MCP_SITE_OPTION    = 'hlb_mcp_site';

if ( is_multisite() ) {
	delete_site_option( HLB_MCP_NETWORK_OPTION );

	$hlb_mcp_site_ids = get_sites(
		[
			'fields' => 'ids',
			'number' => 0,
		]
	);

	foreach ( (array) $hlb_mcp_site_ids as $hlb_mcp_site_id ) {
		switch_to_blog( (int) $hlb_mcp_site_id );
		delete_option( HLB_MCP_SITE_OPTION );
		delete_option( 'hlb_mcp_connections' );
		wp_clear_scheduled_hook( 'hlb_mcp_audit_purge' );
		restore_current_blog();
	}
} else {
	delete_option( HLB_MCP_SITE_OPTION );
	delete_option( 'hlb_mcp_connections' );
}

// Audit log: network-wide table, settings and retention cron.
global $wpdb;
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->base_prefix}hlb_mcp_log" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed table name.
delete_site_option( 'hlb_mcp_audit' );
delete_site_option( 'hlb_mcp_audit_db' );
wp_clear_scheduled_hook( 'hlb_mcp_audit_purge' );
