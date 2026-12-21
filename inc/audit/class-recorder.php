<?php
/**
 * Records ability calls into the audit log.
 *
 * @package HLB\MCP
 */

namespace HLB\MCP\Audit;

use HLB\MCP\Abilities;
use HLB\MCP\Connection;
use HLB\MCP\Registry;
use HLB\MCP\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * One capture point per channel, so each call is one row:
 *
 * - MCP (HTTP and STDIO): the adapter's `mcp.request` observability event,
 *   enriched with what `mcp_adapter_pre_tool_call` saw during that message.
 * - REST (`wp-abilities/v1/.../run`): `rest_post_dispatch`.
 *
 * Internal PHP calls are not recorded.
 */
class Recorder {

	/**
	 * Ability registry.
	 *
	 * @var Registry
	 */
	private $registry;

	/**
	 * Settings resolver.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * State gathered during the current MCP message. STDIO serves many
	 * messages per process, so this is reset on every event.
	 *
	 * @var array
	 */
	private $pending = [];

	/**
	 * REST dispatch start time.
	 *
	 * @var float
	 */
	private $rest_start = 0.0;

	/**
	 * Constructor.
	 *
	 * @param Registry $registry Ability registry.
	 * @param Settings $settings Settings resolver.
	 */
	public function __construct( Registry $registry, Settings $settings ) {
		$this->registry = $registry;
		$this->settings = $settings;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		add_filter( 'mcp_adapter_pre_tool_call', [ $this, 'pre_tool_call' ], 10, 4 );
		add_filter( 'wp_ability_permission_result', [ $this, 'note_permission' ], 10, 3 );
		add_filter( 'rest_pre_dispatch', [ $this, 'rest_start' ], 10, 1 );
		add_filter( 'rest_post_dispatch', [ $this, 'record_rest' ], 10, 3 );
		add_action( 'hlb_mcp_confirmation_requested', [ $this, 'note_preview' ] );
		add_action( Store::CRON_HOOK, [ Store::class, 'purge' ] );
		add_action( 'init', [ $this, 'schedule_purge' ] );
	}

	/**
	 * Schedule the daily retention purge. Scheduled on every site where the
	 * plugin is active, so it keeps running wherever the plugin is; the purge
	 * is global and safe to repeat.
	 *
	 * @return void
	 */
	public function schedule_purge() {
		if ( ! wp_next_scheduled( Store::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', Store::CRON_HOOK );
		}
	}

	/**
	 * Note the input and target site of a tool call on this plugin's server.
	 *
	 * @param mixed  $args      Tool arguments.
	 * @param string $tool_name Tool name.
	 * @param mixed  $tool      MCP tool.
	 * @param mixed  $server    MCP server.
	 * @return mixed Arguments, unchanged.
	 */
	public function pre_tool_call( $args, $tool_name = '', $tool = null, $server = null ) {
		if ( ! $this->is_our_server( $server ) ) {
			return $args;
		}

		$input = is_object( $args ) ? (array) $args : ( is_array( $args ) ? $args : [] );

		$this->pending['blog_id'] = $this->target_blog( $input );

		$limited = $this->rate_limit();
		if ( $limited ) {
			$this->pending['limited'] = true;
			return $limited;
		}
		if ( Store::settings()['log_input'] ) {
			$this->pending['input'] = Store::encode_input( $input );
		}

		return $args;
	}

	/**
	 * Count this connection's tool calls in the current minute.
	 *
	 * Approximate under concurrency: counters are transients.
	 *
	 * @return \WP_Error|null Error when over the limit.
	 */
	private function rate_limit() {
		$limit = Store::settings()['rate_limit'];
		if ( $limit < 1 ) {
			return null;
		}

		$key   = 'hlb_mcp_rl_' . Connection::key( Connection::current() ) . '_' . (int) floor( time() / MINUTE_IN_SECONDS );
		$count = (int) get_transient( $key );

		if ( $count >= $limit ) {
			return new \WP_Error(
				'hlb_mcp_rate_limited',
				/* translators: %d: calls per minute. */
				sprintf( __( 'Rate limit reached: %d calls per minute. Try again shortly.', 'hlb-ability-registry-mcp' ), $limit )
			);
		}

		set_transient( $key, $count + 1, 2 * MINUTE_IN_SECONDS );
		return null;
	}

	/**
	 * Flag a denied permission check, so the entry reads "denied".
	 *
	 * @param bool|\WP_Error $result       Permission result.
	 * @param string         $ability_name Ability name.
	 * @param mixed          $input        Call input.
	 * @return bool|\WP_Error Result, unchanged.
	 */
	public function note_permission( $result, $ability_name = '', $input = null ) {
		if ( true !== $result && in_array( $ability_name, $this->settings->enabled_ids(), true ) ) {
			$this->note_denied( $ability_name, $input );
			if ( is_wp_error( $result ) ) {
				$this->pending['error_code'] = $result->get_error_code();
				$this->pending['message']    = $result->get_error_message();
			}
		}
		return $result;
	}

	/**
	 * Flag that the current call was held for confirmation.
	 *
	 * @return void
	 */
	public function note_preview() {
		$this->pending['preview'] = true;
	}

	/**
	 * Flag a denial, keeping its input and target site. The adapter checks
	 * permission before `mcp_adapter_pre_tool_call`, so denied calls only
	 * reach us here.
	 *
	 * @param string $ability_name Ability name.
	 * @param mixed  $input        Call input.
	 * @return void
	 */
	private function note_denied( $ability_name = '', $input = null ) {
		$input = is_object( $input ) ? (array) $input : ( is_array( $input ) ? $input : [] );

		$this->pending['denied'] = true;
		if ( empty( $this->pending['blog_id'] ) ) {
			$this->pending['blog_id'] = $this->target_blog( $input );
		}
		if ( ! isset( $this->pending['input'] ) && Store::settings()['log_input'] ) {
			$this->pending['input'] = Store::encode_input( $input );
		}
	}

	/**
	 * Handle an adapter observability event for this plugin's server.
	 *
	 * @param string     $event       Event name.
	 * @param array      $tags        Event tags.
	 * @param float|null $duration_ms Duration.
	 * @return void
	 */
	public function record_mcp_event( $event, array $tags, $duration_ms ) {
		$pending       = $this->pending;
		$this->pending = [];

		if ( 'mcp.request' !== $event ) {
			return;
		}

		$method = isset( $tags['method'] ) ? $tags['method'] : '';

		if ( 'initialize' === $method && ! empty( $tags['params']['client_name'] ) ) {
			set_transient( $this->client_key(), (string) $tags['params']['client_name'], 30 * DAY_IN_SECONDS );
			return;
		}

		if ( ! in_array( $method, [ 'tools/call', 'resources/read', 'prompts/get' ], true ) || ! Store::settings()['enabled'] ) {
			return;
		}

		$ability = '';
		if ( ! empty( $tags['ability_name'] ) ) {
			$ability = (string) $tags['ability_name'];
		} elseif ( ! empty( $tags['tool_name'] ) ) {
			$ability = (string) $tags['tool_name'];
		} elseif ( ! empty( $tags['resource_uri'] ) ) {
			$ability = (string) $tags['resource_uri'];
		} elseif ( ! empty( $tags['prompt_name'] ) ) {
			$ability = (string) $tags['prompt_name'];
		}

		$status = ! empty( $pending['preview'] ) ? 'preview' : 'success';
		if ( ! isset( $tags['status'] ) || 'success' !== $tags['status'] ) {
			if ( ! empty( $pending['limited'] ) ) {
				$status = 'limited';
			} elseif ( ! empty( $pending['denied'] ) ) {
				$status = 'denied';
			} else {
				$status = 'error';
			}
		}

		$this->write(
			[
				'blog_id'     => ! empty( $pending['blog_id'] ) ? $pending['blog_id'] : get_current_blog_id(),
				'transport'   => isset( $tags['transport'] ) ? (string) $tags['transport'] : 'mcp',
				'client_name' => (string) get_transient( $this->client_key() ),
				'ability'     => $ability,
				'status'      => $status,
				'error_code'  => $this->detail( $status, $pending, 'error_code', $tags, 'error_code' ),
				'message'     => $this->detail( $status, $pending, 'message', $tags, 'failure_reason' ),
				'duration_ms' => (float) $duration_ms,
				'input'       => isset( $pending['input'] ) ? $pending['input'] : null,
			]
		);
	}

	/**
	 * Error detail for a row: the denial's own code and message when we have
	 * them, else the adapter's.
	 *
	 * @param string $status   Row status.
	 * @param array  $pending  Pending call state.
	 * @param string $own      Pending key.
	 * @param array  $tags     Adapter tags.
	 * @param string $tag      Tag key.
	 * @return string
	 */
	private function detail( $status, array $pending, $own, array $tags, $tag ) {
		if ( in_array( $status, [ 'success', 'preview' ], true ) ) {
			return '';
		}
		if ( 'denied' === $status && ! empty( $pending[ $own ] ) ) {
			return (string) $pending[ $own ];
		}
		return isset( $tags[ $tag ] ) ? (string) $tags[ $tag ] : '';
	}

	/**
	 * Remember when REST dispatch started.
	 *
	 * @param mixed $result Pre-dispatch result.
	 * @return mixed Unchanged.
	 */
	public function rest_start( $result ) {
		$this->rest_start = microtime( true );
		return $result;
	}

	/**
	 * Record a direct REST run of an enabled ability.
	 *
	 * @param \WP_HTTP_Response $response Response.
	 * @param \WP_REST_Server   $server   Server.
	 * @param \WP_REST_Request  $request  Request.
	 * @return \WP_HTTP_Response Unchanged.
	 */
	public function record_rest( $response, $server, $request ) {
		if ( ! $request instanceof \WP_REST_Request || ! preg_match( '#^/wp-abilities/v1/abilities/(.+)/run$#', $request->get_route(), $match ) ) {
			return $response;
		}

		$ability = $match[1];
		if ( ! in_array( $ability, $this->settings->enabled_ids(), true ) || ! Store::settings()['enabled'] ) {
			return $response;
		}

		$input  = $request->get_param( 'input' );
		$input  = is_array( $input ) ? $input : [];
		$data   = $response instanceof \WP_REST_Response ? $response->get_data() : null;
		$status = is_array( $data ) && ! empty( $data['confirmation_required'] ) ? 'preview' : 'success';
		$code   = '';
		$text   = '';

		if ( $response instanceof \WP_REST_Response && $response->is_error() ) {
			$data   = $response->get_data();
			$status = in_array( $response->get_status(), [ 401, 403 ], true ) ? 'denied' : 'error';
			$code   = is_array( $data ) && isset( $data['code'] ) ? (string) $data['code'] : '';
			$text   = is_array( $data ) && isset( $data['message'] ) ? (string) $data['message'] : '';
		}

		$this->write(
			[
				'blog_id'     => $this->target_blog( $input ),
				'transport'   => 'rest',
				'ability'     => $ability,
				'status'      => $status,
				'error_code'  => $code,
				'message'     => $text,
				'duration_ms' => $this->rest_start ? ( microtime( true ) - $this->rest_start ) * 1000 : 0,
				'input'       => Store::settings()['log_input'] ? Store::encode_input( $input ) : null,
			]
		);

		return $response;
	}

	/**
	 * Add the caller's identity and insert.
	 *
	 * @param array $row Call details.
	 * @return void
	 */
	private function write( array $row ) {
		$connection = Connection::current();

		Store::insert(
			array_merge(
				[
					'user_id'          => get_current_user_id(),
					'connection_type'  => $connection['type'],
					'connection_id'    => $connection['id'],
					'connection_label' => $connection['label'],
					'ip'               => 'cli' === $connection['type'] ? '' : $this->ip(),
				],
				$row
			)
		);
	}

	/**
	 * Whether an adapter server object is this plugin's server.
	 *
	 * @param mixed $server MCP server.
	 * @return bool
	 */
	private function is_our_server( $server ) {
		return is_object( $server ) && method_exists( $server, 'get_server_id' ) && $server->get_server_id() === $this->settings->server_slug();
	}

	/**
	 * Blog id a call acts on: the `site` argument in network mode, else this site.
	 *
	 * @param array $input Call input.
	 * @return int
	 */
	private function target_blog( array $input ) {
		if ( ! empty( $input['site'] ) && is_multisite() && is_main_site() && $this->settings->is_network_mode() ) {
			$blog_id = ( new Abilities( $this->registry, $this->settings ) )->resolve_blog_id( $input['site'] );
			if ( $blog_id ) {
				return $blog_id;
			}
		}
		return get_current_blog_id();
	}

	/**
	 * Transient key for the last client name seen on this connection.
	 *
	 * @return string
	 */
	private function client_key() {
		return 'hlb_mcp_client_' . Connection::key( Connection::current() );
	}

	/**
	 * Caller IP from REMOTE_ADDR. Behind a proxy, use the filter.
	 *
	 * @return string
	 */
	private function ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip = filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';

		/**
		 * Filter the IP recorded in the audit log, e.g. to trust a proxy header.
		 *
		 * @param string $ip IP from REMOTE_ADDR.
		 */
		return (string) apply_filters( 'hlb_mcp_audit_ip', $ip );
	}
}
