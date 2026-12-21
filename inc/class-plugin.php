<?php
/**
 * Main plugin orchestrator.
 *
 * @package HLB\MCP
 */

namespace HLB\MCP;

defined( 'ABSPATH' ) || exit;

/**
 * Wires everything together on the appropriate hooks.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Ability registry.
	 *
	 * @var Registry
	 */
	private $registry;

	/**
	 * Settings resolver / store.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Audit recorder.
	 *
	 * @var Audit\Recorder|null
	 */
	private $recorder = null;

	/**
	 * OAuth integration.
	 *
	 * @var OAuth\Integration|null
	 */
	private $oauth = null;

	/**
	 * Retrieve the singleton.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor: build collaborators and register hooks.
	 */
	private function __construct() {
		$this->registry = new Registry();
		$this->settings = new Settings( $this->registry );

		add_action( 'plugins_loaded', [ $this, 'boot' ] );
	}

	/**
	 * Boot once all plugins are available.
	 *
	 * @return void
	 */
	public function boot() {
		// Admin settings UI + dependency detection (the MCP Adapter is not auto-installed).
		if ( is_admin() ) {
			( new Admin( $this->registry, $this->settings ) )->hooks();
			( new Dependency() )->hooks();
			( new Audit\Admin() )->hooks();
		}

		// Audit log.
		Audit\Store::maybe_install();
		$this->recorder = new Audit\Recorder( $this->registry, $this->settings );
		$this->recorder->hooks();
		( new Audit\Privacy() )->hooks();

		// OAuth, when an OAuth server plugin is active.
		$this->oauth = new OAuth\Integration( $this->settings );
		$this->oauth->hooks();

		// Per-connection limits.
		( new Connections\Policy( $this->settings, $this->oauth ) )->hooks();
		if ( is_admin() ) {
			( new Connections\Admin( $this->settings, $this->oauth ) )->hooks();
		}

		// Abilities registration (always, so wp-abilities/v1 + Command Palette see them).
		( new Abilities( $this->registry, $this->settings ) )->hooks();

		// MCP server projection — only if the MCP Adapter is present.
		if ( $this->adapter_available() ) {
			( new Server( $this->registry, $this->settings ) )->hooks();
		}
	}

	/**
	 * Whether the MCP Adapter library/plugin is loaded.
	 *
	 * @return bool
	 */
	public function adapter_available() {
		return class_exists( '\\WP\\MCP\\Core\\McpAdapter' );
	}

	/**
	 * Accessor for the registry.
	 *
	 * @return Registry
	 */
	public function registry() {
		return $this->registry;
	}

	/**
	 * Accessor for the audit recorder.
	 *
	 * @return Audit\Recorder|null
	 */
	public function recorder() {
		return $this->recorder;
	}

	/**
	 * Accessor for the OAuth integration.
	 *
	 * @return OAuth\Integration|null
	 */
	public function oauth() {
		return $this->oauth;
	}

	/**
	 * Deactivation handler. Stops the audit retention cron.
	 *
	 * @return void
	 */
	public static function on_deactivation() {
		wp_clear_scheduled_hook( Audit\Store::CRON_HOOK );
	}

	/**
	 * Accessor for the settings store.
	 *
	 * @return Settings
	 */
	public function settings() {
		return $this->settings;
	}

	/**
	 * Activation handler. Seeds defaults without clobbering existing config.
	 *
	 * @param bool $network_wide Whether the plugin was network-activated.
	 * @return void
	 */
	public static function on_activation( $network_wide = false ) {
		$plugin   = self::instance();
		$settings = $plugin->settings();

		if ( is_multisite() && $network_wide ) {
			$settings->seed_network_defaults();
			return;
		}

		$settings->seed_site_defaults();
	}
}
