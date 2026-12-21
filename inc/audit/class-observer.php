<?php
/**
 * MCP Adapter observability handler that feeds the audit log.
 *
 * Only referenced once the adapter's interface is known to exist.
 *
 * @package HLB\MCP
 */

namespace HLB\MCP\Audit;

use HLB\MCP\Plugin;
use WP\MCP\Infrastructure\Observability\Contracts\McpObservabilityHandlerInterface;

defined( 'ABSPATH' ) || exit;

/**
 * The adapter instantiates this with no arguments.
 */
class Observer implements McpObservabilityHandlerInterface {

	/**
	 * Record an adapter event.
	 *
	 * @param string     $event       Event name.
	 * @param array      $tags        Event tags.
	 * @param float|null $duration_ms Duration.
	 * @return void
	 */
	public function record_event( string $event, array $tags = [], ?float $duration_ms = null ): void {
		$recorder = Plugin::instance()->recorder();
		if ( $recorder ) {
			$recorder->record_mcp_event( $event, $tags, $duration_ms );
		}
	}
}
