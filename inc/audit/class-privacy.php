<?php
/**
 * Personal data export, erasure and policy text for the audit log.
 *
 * @package HLB\MCP
 */

namespace HLB\MCP\Audit;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks the audit log into core's privacy tools.
 */
class Privacy {

	const PER_PAGE = 100;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		add_filter( 'wp_privacy_personal_data_exporters', [ $this, 'register_exporter' ] );
		add_filter( 'wp_privacy_personal_data_erasers', [ $this, 'register_eraser' ] );
		add_action( 'admin_init', [ $this, 'policy_text' ] );
	}

	/**
	 * Register the exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public function register_exporter( $exporters ) {
		$exporters['hlb-mcp-audit'] = [
			'exporter_friendly_name' => __( 'MCP audit log', 'hlb-ability-registry-mcp' ),
			'callback'               => [ $this, 'export' ],
		];
		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public function register_eraser( $erasers ) {
		$erasers['hlb-mcp-audit'] = [
			'eraser_friendly_name' => __( 'MCP audit log', 'hlb-ability-registry-mcp' ),
			'callback'             => [ $this, 'erase' ],
		];
		return $erasers;
	}

	/**
	 * Export a user's entries.
	 *
	 * @param string $email User email.
	 * @param int    $page  1-based page.
	 * @return array
	 */
	public function export( $email, $page = 1 ) {
		$user = get_user_by( 'email', $email );
		if ( ! $user ) {
			return [
				'data' => [],
				'done' => true,
			];
		}

		$rows = Store::for_user( $user->ID, max( 1, (int) $page ), self::PER_PAGE );
		$data = [];

		foreach ( $rows as $row ) {
			$data[] = [
				'group_id'    => 'hlb-mcp-audit',
				'group_label' => __( 'MCP audit log', 'hlb-ability-registry-mcp' ),
				'item_id'     => 'hlb-mcp-audit-' . $row['id'],
				'data'        => [
					[
						'name'  => __( 'Time (UTC)', 'hlb-ability-registry-mcp' ),
						'value' => $row['logged_at'],
					],
					[
						'name'  => __( 'Ability', 'hlb-ability-registry-mcp' ),
						'value' => $row['ability'],
					],
					[
						'name'  => __( 'Status', 'hlb-ability-registry-mcp' ),
						'value' => $row['status'],
					],
					[
						'name'  => __( 'Connection', 'hlb-ability-registry-mcp' ),
						'value' => trim( $row['connection_type'] . ' ' . $row['connection_label'] ),
					],
					[
						'name'  => __( 'IP address', 'hlb-ability-registry-mcp' ),
						'value' => $row['ip'],
					],
				],
			];
		}

		return [
			'data' => $data,
			'done' => count( $rows ) < self::PER_PAGE,
		];
	}

	/**
	 * Anonymize a user's entries. The call records stay for security review.
	 *
	 * @param string $email User email.
	 * @return array
	 */
	public function erase( $email ) {
		$user    = get_user_by( 'email', $email );
		$changed = $user ? Store::anonymize_user( $user->ID ) : 0;

		return [
			'items_removed'  => $changed > 0,
			'items_retained' => false,
			'messages'       => [],
			'done'           => true,
		];
	}

	/**
	 * Suggest privacy policy text.
	 *
	 * @return void
	 */
	public function policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		wp_add_privacy_policy_content(
			__( 'HLB Ability Registry for MCP', 'hlb-ability-registry-mcp' ),
			wp_kses_post(
				wpautop(
					__( 'When a connected tool or AI agent uses this site through MCP or the Abilities REST API, we record the user account, the connection used, the action, its result, the time and the IP address, to keep the site secure. Entries are deleted automatically after the retention period set by the site administrator.', 'hlb-ability-registry-mcp' )
				)
			)
		);
	}
}
