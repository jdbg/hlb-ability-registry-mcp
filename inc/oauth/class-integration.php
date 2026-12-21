<?php
/**
 * Optional OAuth support for the MCP endpoint.
 *
 * @package HLB\MCP
 */

namespace HLB\MCP\OAuth;

use HLB\MCP\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Works with an OAuth server plugin the site owner installs. Does nothing
 * unless one is active; Application Passwords keep working either way.
 */
class Integration {

	/**
	 * Settings resolver.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Active provider, resolved once.
	 *
	 * @var Provider|null|false False until resolved.
	 */
	private $provider = false;

	/**
	 * REST route of the request being handled.
	 *
	 * @var string
	 */
	private $route = '';

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings resolver.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Register hooks when a provider is active.
	 *
	 * @return void
	 */
	public function hooks() {
		$provider = $this->provider();
		if ( ! $provider ) {
			return;
		}

		$provider->protect( $this );

		// Before the provider adds its challenge (priority 10), so it knows the route.
		add_filter( 'rest_post_dispatch', [ $this, 'note_route' ], 5, 3 );
		add_filter( 'rest_pre_dispatch', [ $this, 'reject_query_token' ], 5, 3 );
		add_filter( 'hlb_mcp_connection', [ $this, 'connection' ] );
	}

	/**
	 * The active provider.
	 *
	 * @return Provider|null
	 */
	public function provider() {
		if ( false !== $this->provider ) {
			return $this->provider;
		}

		$builtin  = new Wp_Oauth2();
		$provider = $builtin->is_active() ? $builtin : null;

		/**
		 * Filter the OAuth provider used for the MCP endpoint.
		 *
		 * Return an object implementing HLB\MCP\OAuth\Provider to use another
		 * OAuth server plugin, or null to turn OAuth support off.
		 *
		 * @param Provider|null $provider Detected provider.
		 */
		$provider = apply_filters( 'hlb_mcp_oauth_provider', $provider );

		$this->provider = $provider instanceof Provider && $provider->is_active() ? $provider : null;
		return $this->provider;
	}

	/**
	 * The MCP endpoint's path relative to the home URL, or '' when it has none
	 * (plain permalinks put the route in the query string, which OAuth
	 * resource metadata can't describe).
	 *
	 * @return string
	 */
	public function resource_path() {
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return '';
		}

		$endpoint = (string) wp_parse_url( $this->settings->endpoint_url(), PHP_URL_PATH );
		$home     = (string) wp_parse_url( home_url(), PHP_URL_PATH );

		if ( '' !== $home && 0 === strpos( $endpoint, untrailingslashit( $home ) ) ) {
			$endpoint = substr( $endpoint, strlen( untrailingslashit( $home ) ) );
		}
		return untrailingslashit( '/' . ltrim( $endpoint, '/' ) );
	}

	/**
	 * Full URL clients use as the OAuth resource.
	 *
	 * @return string
	 */
	public function resource_url() {
		$path = $this->resource_path();
		return '' === $path ? '' : untrailingslashit( home_url( $path ) );
	}

	/**
	 * Metadata document URL for the endpoint, or '' when unavailable.
	 *
	 * @return string
	 */
	public function metadata_url() {
		$provider = $this->provider();
		$path     = $this->resource_path();
		return $provider && '' !== $path ? $provider->metadata_url( $path ) : '';
	}

	/**
	 * Scopes advertised for the endpoint.
	 *
	 * @return string[]
	 */
	public function scopes() {
		/**
		 * Filter the OAuth scopes advertised for the MCP endpoint.
		 *
		 * @param string[] $scopes Scopes.
		 */
		return array_values( array_filter( (array) apply_filters( 'hlb_mcp_oauth_scopes', [] ), 'is_string' ) );
	}

	/**
	 * Whether the current REST request is for this plugin's MCP route.
	 *
	 * @return bool
	 */
	public function is_resource_request() {
		return '' !== $this->route && $this->route === $this->route_path();
	}

	/**
	 * This plugin's MCP REST route.
	 *
	 * @return string
	 */
	private function route_path() {
		return '/' . $this->settings->server_slug() . '/' . Settings::ROUTE;
	}

	/**
	 * Remember the route before the provider builds its challenge.
	 *
	 * @param mixed $response Response.
	 * @param mixed $server   Server.
	 * @param mixed $request  Request.
	 * @return mixed Unchanged.
	 */
	public function note_route( $response, $server = null, $request = null ) {
		if ( $request instanceof \WP_REST_Request ) {
			$this->route = untrailingslashit( (string) $request->get_route() );
		}
		return $response;
	}

	/**
	 * Refuse access tokens sent in the query string on the MCP route.
	 *
	 * @param mixed $result  Pre-dispatch result.
	 * @param mixed $server  Server.
	 * @param mixed $request Request.
	 * @return mixed
	 */
	public function reject_query_token( $result, $server = null, $request = null ) {
		if ( null !== $result || ! $request instanceof \WP_REST_Request ) {
			return $result;
		}

		// phpcs:ignore HM.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Recommended -- presence check only.
		if ( isset( $_GET['access_token'] ) && untrailingslashit( (string) $request->get_route() ) === $this->route_path() ) {
			return new \WP_Error(
				'hlb_mcp_token_in_query',
				__( 'Send the access token in the Authorization header, not the URL.', 'hlb-ability-registry-mcp' ),
				[ 'status' => 400 ]
			);
		}
		return $result;
	}

	/**
	 * Report OAuth clients as the connection.
	 *
	 * @param array $connection Connection.
	 * @return array
	 */
	public function connection( $connection ) {
		if ( ! in_array( $connection['type'] ?? '', [ 'session', 'anonymous' ], true ) ) {
			return $connection;
		}

		$client = $this->provider() ? $this->provider()->client() : null;
		if ( ! $client ) {
			return $connection;
		}

		return [
			'type'  => 'oauth',
			'id'    => $client['id'],
			'label' => $client['label'],
		];
	}

	/**
	 * Build a Bearer challenge from parameters.
	 *
	 * @param array $params Challenge parameters.
	 * @return string
	 */
	public static function build_challenge( array $params ) {
		$parts = [];
		foreach ( $params as $key => $value ) {
			$parts[] = sprintf( '%s="%s"', $key, addcslashes( (string) $value, '"\\' ) );
		}
		return 'Bearer ' . implode( ', ', $parts );
	}
}
