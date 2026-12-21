<?php
/**
 * Contract for an OAuth server plugin this plugin can work with.
 *
 * @package HLB\MCP
 */

namespace HLB\MCP\OAuth;

defined( 'ABSPATH' ) || exit;

/**
 * An OAuth server installed separately by the site owner. This plugin never
 * issues tokens itself; a provider tells it who is calling and points the
 * provider's discovery documents at this plugin's MCP endpoint.
 */
interface Provider {

	/**
	 * Short machine name.
	 *
	 * @return string
	 */
	public function id(): string;

	/**
	 * Name shown in the admin.
	 *
	 * @return string
	 */
	public function label(): string;

	/**
	 * Whether the provider's plugin is loaded.
	 *
	 * @return bool
	 */
	public function is_active(): bool;

	/**
	 * The OAuth client behind the current request.
	 *
	 * @return array|null Keys id, label, scopes (list, or null when the provider has none); null when the request is not OAuth.
	 */
	public function client(): ?array;

	/**
	 * Whether access tokens carry granted scopes this plugin can enforce.
	 *
	 * @return bool
	 */
	public function supports_scopes(): bool;

	/**
	 * Registered, approved clients.
	 *
	 * @return array[] Each with keys id and label.
	 */
	public function clients(): array;

	/**
	 * URL of the protected resource metadata document for a site-relative path.
	 *
	 * @param string $resource_path Path relative to the home URL, e.g. /wp-json/hlb_example_com/mcp.
	 * @return string
	 */
	public function metadata_url( string $resource_path ): string;

	/**
	 * Hook into the provider so its 401 challenge and metadata describe the MCP endpoint.
	 *
	 * @param Integration $integration Integration, for the endpoint path and scopes.
	 * @return void
	 */
	public function protect( Integration $integration ): void;
}
