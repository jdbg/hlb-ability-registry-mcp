<?php
/**
 * Audit log screens and settings.
 *
 * @package HLB\MCP
 */

namespace HLB\MCP\Audit;

defined( 'ABSPATH' ) || exit;

/**
 * Tools → MCP Audit Log on each site; Network Admin → Settings → MCP Audit Log
 * on multisite, where the settings live.
 */
class Admin {

	const SLUG   = 'hlb-mcp-audit';
	const ACTION = 'hlb_mcp_audit_save';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'admin_menu', [ $this, 'register_site_page' ] );
		add_action( 'network_admin_menu', [ $this, 'register_network_page' ] );
		add_action( 'admin_post_' . self::ACTION, [ $this, 'handle_save' ] );
	}

	/**
	 * Site page under Tools.
	 *
	 * @return void
	 */
	public function register_site_page() {
		add_management_page(
			__( 'MCP Audit Log', 'hlb-ability-registry-mcp' ),
			__( 'MCP Audit Log', 'hlb-ability-registry-mcp' ),
			'manage_options',
			self::SLUG,
			[ $this, 'render_site_page' ]
		);
	}

	/**
	 * Network page under Settings.
	 *
	 * @return void
	 */
	public function register_network_page() {
		add_submenu_page(
			'settings.php',
			__( 'MCP Audit Log', 'hlb-ability-registry-mcp' ),
			__( 'MCP Audit Log', 'hlb-ability-registry-mcp' ),
			'manage_network_options',
			self::SLUG,
			[ $this, 'render_network_page' ]
		);
	}

	/**
	 * Capability needed to change audit settings.
	 *
	 * @return string
	 */
	private function settings_cap() {
		return is_multisite() ? 'manage_network_options' : 'manage_options';
	}

	/**
	 * Render the site page.
	 *
	 * @return void
	 */
	public function render_site_page() {
		$this->render( get_current_blog_id(), ! is_multisite() );
	}

	/**
	 * Render the network page.
	 *
	 * @return void
	 */
	public function render_network_page() {
		$this->render( 0, true );
	}

	/**
	 * Render settings (when editable here) and the log.
	 *
	 * @param int  $blog_id       Site to list, 0 for all.
	 * @param bool $show_settings Whether to show the settings form.
	 * @return void
	 */
	private function render( $blog_id, $show_settings ) {
		if ( ! class_exists( '\\WP_List_Table' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		}

		$table = new List_Table( $blog_id );
		$table->prepare_items();
		$settings = Store::settings();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'MCP Audit Log', 'hlb-ability-registry-mcp' ); ?></h1>
			<?php
			// phpcs:ignore HM.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Recommended -- display-only flag.
			if ( isset( $_GET['hlb_updated'] ) ) {
				printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html__( 'Settings saved.', 'hlb-ability-registry-mcp' ) );
			}
			if ( ! $settings['enabled'] ) {
				printf( '<div class="notice notice-warning"><p>%s</p></div>', esc_html__( 'Recording is off. New calls are not logged.', 'hlb-ability-registry-mcp' ) );
			}
			?>
			<p><?php esc_html_e( 'Calls made through MCP and the Abilities REST API to the abilities this plugin exposes.', 'hlb-ability-registry-mcp' ); ?></p>

			<?php if ( $show_settings ) : ?>
				<?php $this->render_settings( $settings ); ?>
			<?php else : ?>
				<p class="description"><?php esc_html_e( 'Recording and retention are managed by the network administrator.', 'hlb-ability-registry-mcp' ); ?></p>
			<?php endif; ?>

			<?php $table->views(); ?>
			<form method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
				<?php $table->search_box( __( 'Search', 'hlb-ability-registry-mcp' ), 'hlb-mcp-audit-search' ); ?>
				<?php $table->display(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Settings form.
	 *
	 * @param array $settings Current settings.
	 * @return void
	 */
	private function render_settings( array $settings ) {
		?>
		<details class="hlb-mcp-audit-settings">
			<summary><strong><?php esc_html_e( 'Settings', 'hlb-ability-registry-mcp' ); ?></strong></summary>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<?php wp_nonce_field( self::ACTION ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Recording', 'hlb-ability-registry-mcp' ); ?></th>
						<td><label><input type="checkbox" name="hlb_mcp_audit[enabled]" value="1" <?php checked( $settings['enabled'] ); ?>> <?php esc_html_e( 'Record calls', 'hlb-ability-registry-mcp' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Input', 'hlb-ability-registry-mcp' ); ?></th>
						<td>
							<label><input type="checkbox" name="hlb_mcp_audit[log_input]" value="1" <?php checked( $settings['log_input'] ); ?>> <?php esc_html_e( 'Store what each call sent', 'hlb-ability-registry-mcp' ); ?></label>
							<p class="description"><?php esc_html_e( 'Can include personal data such as post content or comment text. Secret-looking fields are masked and input is cut at 4 KB.', 'hlb-ability-registry-mcp' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="hlb-mcp-retention"><?php esc_html_e( 'Keep entries for', 'hlb-ability-registry-mcp' ); ?></label></th>
						<td><input id="hlb-mcp-retention" type="number" min="1" max="3650" class="small-text" name="hlb_mcp_audit[retention_days]" value="<?php echo esc_attr( $settings['retention_days'] ); ?>"> <?php esc_html_e( 'days', 'hlb-ability-registry-mcp' ); ?></td>
					</tr>
					<tr>
						<th scope="row"><label for="hlb-mcp-rate-limit"><?php esc_html_e( 'Rate limit', 'hlb-ability-registry-mcp' ); ?></label></th>
						<td>
							<input id="hlb-mcp-rate-limit" type="number" min="0" max="10000" class="small-text" name="hlb_mcp_audit[rate_limit]" value="<?php echo esc_attr( $settings['rate_limit'] ); ?>"> <?php esc_html_e( 'MCP tool calls per minute, per connection', 'hlb-ability-registry-mcp' ); ?>
							<p class="description"><?php esc_html_e( '0 turns it off. Calls over the limit are refused and logged as rate limited.', 'hlb-ability-registry-mcp' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Destructive abilities', 'hlb-ability-registry-mcp' ); ?></th>
						<td>
							<label><input type="checkbox" name="hlb_mcp_audit[confirm_destructive]" value="1" <?php checked( $settings['confirm_destructive'] ); ?>> <?php esc_html_e( 'Ask for confirmation before they run', 'hlb-ability-registry-mcp' ); ?></label>
							<p class="description"><?php esc_html_e( 'The first call returns a preview and a one-time token; the agent repeats the call with the token to go ahead. Applies to this plugin\'s abilities over MCP and REST.', 'hlb-ability-registry-mcp' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Save settings', 'hlb-ability-registry-mcp' ) ); ?>
			</form>
		</details>
		<?php
	}

	/**
	 * Save settings.
	 *
	 * @return void
	 */
	public function handle_save() {
		if ( ! current_user_can( $this->settings_cap() ) ) {
			wp_die( esc_html__( 'Permission denied.', 'hlb-ability-registry-mcp' ) );
		}
		check_admin_referer( self::ACTION );

		// phpcs:ignore HM.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Store::save_settings() casts every value.
		$raw = isset( $_POST['hlb_mcp_audit'] ) ? (array) wp_unslash( $_POST['hlb_mcp_audit'] ) : [];
		$raw = array_merge( Store::settings(), [
			'enabled' => false,
			'log_input' => false,
		], $raw );
		Store::save_settings( $raw );

		$base = is_multisite() ? network_admin_url( 'settings.php?page=' . self::SLUG ) : admin_url( 'tools.php?page=' . self::SLUG );
		wp_safe_redirect( add_query_arg( 'hlb_updated', '1', $base ) );
		exit;
	}
}
