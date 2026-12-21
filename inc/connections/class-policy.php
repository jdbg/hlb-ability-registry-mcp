<?php
/**
 * Per-connection limits: ability allow-lists and OAuth scopes.
 *
 * @package HLB\MCP
 */

namespace HLB\MCP\Connections;

use HLB\MCP\Connection;
use HLB\MCP\OAuth\Integration;
use HLB\MCP\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Narrows what a credential may do below what its user can do.
 *
 * Enforced in `wp_ability_permission_result`, so the same limits apply to
 * MCP and to the Abilities REST API. Tools a connection may not use are also
 * dropped from its MCP tool list.
 */
class Policy {

	const OPTION = 'hlb_mcp_connections';

	const SCOPE_READ        = 'mcp:read';
	const SCOPE_WRITE       = 'mcp:write';
	const SCOPE_DESTRUCTIVE = 'mcp:destructive';

	/**
	 * Settings resolver.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * OAuth integration.
	 *
	 * @var Integration
	 */
	private $oauth;

	/**
	 * Constructor.
	 *
	 * @param Settings    $settings Settings resolver.
	 * @param Integration $oauth    OAuth integration.
	 */
	public function __construct( Settings $settings, Integration $oauth ) {
		$this->settings = $settings;
		$this->oauth    = $oauth;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		// Before the audit recorder (10), so its entry reads "denied".
		add_filter( 'wp_ability_permission_result', [ $this, 'check' ], 5, 2 );
		add_filter( 'mcp_adapter_tools_list', [ $this, 'filter_tools' ], 10, 2 );
		add_filter( 'mcp_adapter_resources_list', [ $this, 'filter_resources' ], 10, 2 );
		add_filter( 'mcp_adapter_prompts_list', [ $this, 'filter_prompts' ], 10, 2 );
		add_filter( 'hlb_mcp_oauth_scopes', [ $this, 'advertised_scopes' ] );
	}

	/**
	 * Option key for a connection, or '' for connections without limits (CLI, sessions).
	 *
	 * @param array $connection Connection from Connection::current().
	 * @return string
	 */
	public static function key( array $connection ) {
		if ( ! in_array( $connection['type'], [ 'app_password', 'oauth' ], true ) || '' === $connection['id'] ) {
			return '';
		}
		return $connection['type'] . ':' . $connection['id'];
	}

	/**
	 * Stored rules for this site.
	 *
	 * @return array<string, array{mode: string, abilities: string[]}>
	 */
	public static function rules() {
		$rules = get_option( self::OPTION, [] );
		return is_array( $rules ) ? $rules : [];
	}

	/**
	 * Save the rule for one connection.
	 *
	 * @param string   $key       Connection key.
	 * @param string   $mode      all or custom.
	 * @param string[] $abilities Allowed ability ids when custom.
	 * @return void
	 */
	public static function save_rule( $key, $mode, array $abilities ) {
		$rules = self::rules();
		if ( 'custom' === $mode ) {
			$rules[ $key ] = [
				'mode'      => 'custom',
				'abilities' => array_values( array_unique( array_map( 'strval', $abilities ) ) ),
			];
		} else {
			unset( $rules[ $key ] );
		}
		update_option( self::OPTION, $rules, false );
	}

	/**
	 * Whether a connection's allow-list permits an ability.
	 *
	 * @param string $ability    Ability id.
	 * @param array  $connection Connection.
	 * @return bool
	 */
	public static function allows( $ability, array $connection ) {
		$key = self::key( $connection );
		if ( '' === $key ) {
			return true;
		}

		$rules = self::rules();
		if ( empty( $rules[ $key ] ) || 'custom' !== $rules[ $key ]['mode'] ) {
			return true;
		}
		return in_array( $ability, (array) $rules[ $key ]['abilities'], true );
	}

	/**
	 * Scope an ability needs, from its annotations.
	 *
	 * @param string $ability Ability id.
	 * @return string
	 */
	public static function scope_for( $ability ) {
		$object = function_exists( 'wp_has_ability' ) && wp_has_ability( $ability ) ? wp_get_ability( $ability ) : null;
		$notes  = $object ? (array) ( $object->get_meta()['annotations'] ?? [] ) : [];

		if ( ! empty( $notes['destructive'] ) ) {
			$scope = self::SCOPE_DESTRUCTIVE;
		} elseif ( ! empty( $notes['readonly'] ) ) {
			$scope = self::SCOPE_READ;
		} else {
			$scope = self::SCOPE_WRITE;
		}

		/**
		 * Filter the OAuth scope an ability needs.
		 *
		 * @param string $scope   mcp:read, mcp:write or mcp:destructive.
		 * @param string $ability Ability id.
		 */
		return (string) apply_filters( 'hlb_mcp_ability_scope', $scope, $ability );
	}

	/**
	 * Whether granted scopes cover a required one. Destructive covers write,
	 * write covers read.
	 *
	 * @param string   $required Required scope.
	 * @param string[] $granted  Granted scopes.
	 * @return bool
	 */
	public static function scopes_cover( $required, array $granted ) {
		$implied = [
			self::SCOPE_READ        => [ self::SCOPE_READ, self::SCOPE_WRITE, self::SCOPE_DESTRUCTIVE ],
			self::SCOPE_WRITE       => [ self::SCOPE_WRITE, self::SCOPE_DESTRUCTIVE ],
			self::SCOPE_DESTRUCTIVE => [ self::SCOPE_DESTRUCTIVE ],
		];
		$accepts = $implied[ $required ] ?? [ $required ];
		return (bool) array_intersect( $accepts, $granted );
	}

	/**
	 * Scopes granted to the current OAuth request, or null when not enforceable.
	 *
	 * @param array $connection Connection.
	 * @return string[]|null
	 */
	private function granted_scopes( array $connection ) {
		$provider = $this->oauth->provider();
		if ( 'oauth' !== $connection['type'] || ! $provider || ! $provider->supports_scopes() ) {
			return null;
		}
		$client = $provider->client();
		return is_array( $client ) && is_array( $client['scopes'] ?? null ) ? $client['scopes'] : null;
	}

	/**
	 * Why the current connection may not use an ability, or null when it may.
	 *
	 * @param string $ability Ability id.
	 * @return \WP_Error|null
	 */
	public function refusal( $ability ) {
		$connection = Connection::current();

		if ( ! self::allows( $ability, $connection ) ) {
			return new \WP_Error(
				'hlb_mcp_connection_not_allowed',
				__( 'This connection is not allowed to use this ability.', 'hlb-ability-registry-mcp' ),
				[ 'status' => 403 ]
			);
		}

		$granted = $this->granted_scopes( $connection );
		if ( null !== $granted ) {
			$scope = self::scope_for( $ability );
			if ( ! self::scopes_cover( $scope, $granted ) ) {
				return new \WP_Error(
					'insufficient_scope',
					/* translators: %s: OAuth scope. */
					sprintf( __( 'This connection needs the %s scope.', 'hlb-ability-registry-mcp' ), $scope ),
					[
						'status' => 403,
						'scope'  => $scope,
					]
				);
			}
		}
		return null;
	}

	/**
	 * Apply the limits to an ability permission check.
	 *
	 * @param bool|\WP_Error $result  Permission result.
	 * @param string         $ability Ability id.
	 * @return bool|\WP_Error
	 */
	public function check( $result, $ability = '' ) {
		if ( true !== $result || ! in_array( $ability, $this->settings->enabled_ids(), true ) ) {
			return $result;
		}
		$refusal = $this->refusal( $ability );
		return $refusal ? $refusal : $result;
	}

	/**
	 * Drop tools the connection may not use from this plugin's tool list.
	 *
	 * @param array $tools  Tool records.
	 * @param mixed $server MCP server.
	 * @return array
	 */
	public function filter_tools( $tools, $server = null ) {
		return $this->filter_list( $tools, $server, 'name', 'get_mcp_tool' );
	}

	/**
	 * Hide resources this connection can't read.
	 *
	 * @param array  $resources Resource DTOs.
	 * @param object $server    MCP server.
	 * @return array
	 */
	public function filter_resources( $resources, $server = null ) {
		return $this->filter_list( $resources, $server, 'uri', 'get_mcp_resource' );
	}

	/**
	 * Hide prompts this connection can't use.
	 *
	 * @param array  $prompts Prompt DTOs.
	 * @param object $server  MCP server.
	 * @return array
	 */
	public function filter_prompts( $prompts, $server = null ) {
		return $this->filter_list( $prompts, $server, 'name', 'get_mcp_prompt' );
	}

	/**
	 * Drop list entries whose ability the connection may not use.
	 *
	 * @param array  $items  DTOs.
	 * @param object $server MCP server.
	 * @param string $field  DTO field naming the component.
	 * @param string $getter Server method returning the component.
	 * @return array
	 */
	private function filter_list( $items, $server, $field, $getter ) {
		if ( ! is_array( $items ) || ! is_object( $server ) || ! method_exists( $server, 'get_server_id' ) || $server->get_server_id() !== $this->settings->server_slug() ) {
			return $items;
		}

		return array_values(
			array_filter(
				$items,
				function ( $item ) use ( $server, $field, $getter ) {
					$name    = is_object( $item ) && method_exists( $item, 'get' ) ? (string) $item->get( $field ) : '';
					$mcp     = '' !== $name && method_exists( $server, $getter ) ? $server->$getter( $name ) : null;
					$context = $mcp && method_exists( $mcp, 'get_observability_context' ) ? $mcp->get_observability_context() : [];
					$ability = $context['ability_name'] ?? '';
					return '' === $ability || null === $this->refusal( $ability );
				}
			)
		);
	}

	/**
	 * Advertise scopes only when the provider can enforce them; otherwise
	 * clients would request scopes the server may reject.
	 *
	 * @param string[] $scopes Scopes.
	 * @return string[]
	 */
	public function advertised_scopes( $scopes ) {
		$provider = $this->oauth->provider();
		if ( $provider && $provider->supports_scopes() ) {
			return array_values( array_unique( array_merge( (array) $scopes, [ self::SCOPE_READ, self::SCOPE_WRITE, self::SCOPE_DESTRUCTIVE ] ) ) );
		}
		return $scopes;
	}
}
