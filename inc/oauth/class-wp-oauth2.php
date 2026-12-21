<?php
/**
 * Provider for the "OAuth 2 for WordPress" server plugin (WP-API/OAuth2 and compatible forks).
 *
 * @package HLB\MCP
 */

namespace HLB\MCP\OAuth;

defined( 'ABSPATH' ) || exit;

/**
 * Uses that plugin's public functions and filters only. Nothing is bundled.
 */
class Wp_Oauth2 implements Provider {

	/**
	 * Client resolved for this request.
	 *
	 * @var array|null|false False until resolved.
	 */
	private $client = false;

	/**
	 * Short machine name.
	 *
	 * @return string
	 */
	public function id(): string {
		return 'wp-oauth2';
	}

	/**
	 * Name shown in the admin.
	 *
	 * @return string
	 */
	public function label(): string {
		return 'OAuth 2 for WordPress';
	}

	/**
	 * Whether the plugin is loaded, with the discovery and token APIs this needs.
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		return function_exists( '\WP\OAuth2\Well_Known\get_protected_resource_metadata_url' )
			&& function_exists( '\WP\OAuth2\Authentication\get_provided_token' )
			&& class_exists( '\WP\OAuth2\Tokens\Access_Token' );
	}

	/**
	 * The OAuth client behind the current request.
	 *
	 * @return array|null
	 */
	public function client(): ?array {
		if ( false !== $this->client ) {
			return $this->client;
		}

		$this->client = null;

		$value = \WP\OAuth2\Authentication\get_provided_token();
		if ( empty( $value ) ) {
			return null;
		}

		$token = \WP\OAuth2\Tokens\Access_Token::get_by_id( $value );
		if ( ! $token || $token->is_expired() ) {
			return null;
		}

		$client = $token->get_client();
		if ( ! $client ) {
			return null;
		}

		$this->client = [
			'id'     => (string) $client->get_id(),
			'label'  => (string) $client->get_name(),
			'scopes' => null,
		];
		return $this->client;
	}

	/**
	 * Scopes are not enforced by this server yet, so none are advertised.
	 *
	 * @return bool
	 */
	public function supports_scopes(): bool {
		return false;
	}

	/**
	 * Approved clients.
	 *
	 * @return array[]
	 */
	public function clients(): array {
		$posts = get_posts(
			[
				'post_type'      => 'oauth2_client',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'title',
				'order'          => 'ASC',
			]
		);

		$clients = [];
		foreach ( $posts as $post ) {
			$client = \WP\OAuth2\Client::get_by_post_id( $post->ID );
			if ( $client ) {
				$clients[] = [
					'id'    => (string) $client->get_id(),
					'label' => (string) $client->get_name(),
				];
			}
		}
		return $clients;
	}

	/**
	 * Metadata document URL for a site-relative path.
	 *
	 * @param string $resource_path Path relative to the home URL.
	 * @return string
	 */
	public function metadata_url( string $resource_path ): string {
		return \WP\OAuth2\Well_Known\get_protected_resource_metadata_url( $resource_path );
	}

	/**
	 * Point the 401 challenge and the metadata document at the MCP endpoint.
	 *
	 * @param Integration $integration Integration.
	 * @return void
	 */
	public function protect( Integration $integration ): void {
		add_filter(
			'oauth2.www_authenticate_challenge',
			function ( $challenge, $params ) use ( $integration ) {
				$path = $integration->resource_path();
				if ( '' === $path || ! $integration->is_resource_request() ) {
					return $challenge;
				}

				$params                      = is_array( $params ) ? $params : [];
				$params['resource_metadata'] = $this->metadata_url( $path );

				return Integration::build_challenge( $params );
			},
			10,
			2
		);

		add_filter(
			'oauth2.well_known_protected_resource_metadata',
			function ( $metadata, $sub_path ) use ( $integration ) {
				$path = $integration->resource_path();
				if ( '' === $path || untrailingslashit( (string) $sub_path ) !== $path ) {
					return $metadata;
				}

				// MCP forbids tokens in the query string.
				$metadata['bearer_methods_supported'] = [ 'header' ];

				$scopes = $integration->scopes();
				if ( $scopes ) {
					$metadata['scopes_supported'] = $scopes;
				}
				return $metadata;
			},
			10,
			2
		);
	}
}
