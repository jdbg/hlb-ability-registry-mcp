<?php
/**
 * Settings → MCP Connections screen.
 *
 * @package HLB\MCP
 */

namespace HLB\MCP\Connections;

use HLB\MCP\OAuth\Integration;
use HLB\MCP\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Lists the credentials that can reach the MCP endpoint and lets an admin
 * narrow each one to a subset of the enabled abilities.
 */
class Admin {

	const SLUG   = 'hlb-mcp-connections';
	const ACTION = 'hlb_mcp_connections_save';

	/**
	 * Settings resolver.
	 *
	 * @var Settings
	 */
	protected $settings;

	/**
	 * OAuth integration.
	 *
	 * @var Integration
	 */
	protected $oauth;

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
		add_action( 'admin_menu', [ $this, 'register_page' ] );
		add_action( 'admin_post_' . self::ACTION, [ $this, 'handle_save' ] );
	}

	/**
	 * Add the page under Settings.
	 *
	 * @return void
	 */
	public function register_page() {
		add_options_page(
			__( 'MCP Connections', 'hlb-ability-registry-mcp' ),
			__( 'MCP Connections', 'hlb-ability-registry-mcp' ),
			'manage_options',
			self::SLUG,
			[ $this, 'render' ]
		);
	}

	/**
	 * Connections that can reach the endpoint on this site.
	 *
	 * @return array[] Each with key, type, label, detail.
	 */
	public function connections() {
		$list = [];

		$users = get_users(
			[
				'meta_key'     => '_application_passwords', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- admin screen.
				'meta_compare' => 'EXISTS',
				'fields'       => [ 'ID', 'user_login' ],
				'number'       => 200,
			]
		);

		foreach ( $users as $user ) {
			foreach ( \WP_Application_Passwords::get_user_application_passwords( (int) $user->ID ) as $item ) {
				$detail = $user->user_login;
				if ( ! empty( $item['last_used'] ) ) {
					/* translators: 1: username, 2: date. */
					$detail = sprintf( __( '%1$s, last used %2$s', 'hlb-ability-registry-mcp' ), $user->user_login, wp_date( get_option( 'date_format' ), (int) $item['last_used'] ) );
				}

				$list[] = [
					'key'    => 'app_password:' . $item['uuid'],
					'type'   => __( 'Application Password', 'hlb-ability-registry-mcp' ),
					'label'  => (string) $item['name'],
					'detail' => $detail,
				];
			}
		}

		$provider = $this->oauth->provider();
		if ( $provider ) {
			foreach ( $provider->clients() as $client ) {
				$list[] = [
					'key'    => 'oauth:' . $client['id'],
					'type'   => __( 'OAuth client', 'hlb-ability-registry-mcp' ),
					'label'  => $client['label'],
					'detail' => $client['id'],
				];
			}
		}

		return $list;
	}

	/**
	 * Enabled abilities as id => label.
	 *
	 * @return array<string, string>
	 */
	protected function ability_labels() {
		$labels = [];
		foreach ( $this->settings->enabled_ids() as $id ) {
			$ability       = function_exists( 'wp_get_ability' ) ? wp_get_ability( $id ) : null;
			$labels[ $id ] = $ability ? $ability->get_label() : $id;
		}
		return $labels;
	}

	/**
	 * Render the page.
	 *
	 * @return void
	 */
	public function render() {
		$connections = $this->connections();
		$rules       = Policy::rules();
		$abilities   = $this->ability_labels();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'MCP Connections', 'hlb-ability-registry-mcp' ); ?></h1>
			<?php
			// phpcs:ignore HM.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Recommended -- display-only flag.
			if ( isset( $_GET['hlb_updated'] ) ) {
				printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html__( 'Connections saved.', 'hlb-ability-registry-mcp' ) );
			}
			$this->render_intro();
			?>

			<h2><?php esc_html_e( 'Connections', 'hlb-ability-registry-mcp' ); ?></h2>
			<p><?php esc_html_e( 'Each connection can use the abilities enabled for this site, within its user\'s capabilities. Limit a connection to fewer abilities here.', 'hlb-ability-registry-mcp' ); ?></p>

			<?php if ( empty( $connections ) ) : ?>
				<p><em><?php esc_html_e( 'No Application Passwords or OAuth clients yet.', 'hlb-ability-registry-mcp' ); ?></em></p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
					<?php wp_nonce_field( self::ACTION ); ?>
					<table class="widefat striped hlb-mcp-connections">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Connection', 'hlb-ability-registry-mcp' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Allowed abilities', 'hlb-ability-registry-mcp' ); ?></th>
							</tr>
						</thead>
						<tbody>
						<?php foreach ( $connections as $i => $connection ) : ?>
							<?php
							$rule    = $rules[ $connection['key'] ] ?? [];
							$custom  = 'custom' === ( $rule['mode'] ?? '' );
							$allowed = $custom ? (array) $rule['abilities'] : [];
							$name    = 'hlb_conn[' . $i . ']';
							?>
							<tr>
								<td>
									<strong><?php echo esc_html( $connection['label'] ); ?></strong><br>
									<span class="description"><?php echo esc_html( $connection['type'] . ' · ' . $connection['detail'] ); ?></span>
									<input type="hidden" name="<?php echo esc_attr( $name . '[key]' ); ?>" value="<?php echo esc_attr( $connection['key'] ); ?>">
								</td>
								<td>
									<label><input type="radio" name="<?php echo esc_attr( $name . '[mode]' ); ?>" value="all" <?php checked( ! $custom ); ?>> <?php esc_html_e( 'All enabled abilities', 'hlb-ability-registry-mcp' ); ?></label><br>
									<label><input type="radio" name="<?php echo esc_attr( $name . '[mode]' ); ?>" value="custom" <?php checked( $custom ); ?>> <?php esc_html_e( 'Only these:', 'hlb-ability-registry-mcp' ); ?></label>
									<details<?php echo $custom ? ' open' : ''; ?>>
										<summary>
										<?php
										/* translators: 1: allowed count, 2: total count. */
										echo esc_html( sprintf( __( '%1$d of %2$d selected', 'hlb-ability-registry-mcp' ), count( array_intersect( $allowed, array_keys( $abilities ) ) ), count( $abilities ) ) );
										?>
										</summary>
										<fieldset class="hlb-mcp-connection-abilities">
											<?php foreach ( $abilities as $id => $label ) : ?>
												<label><input type="checkbox" name="<?php echo esc_attr( $name . '[abilities][]' ); ?>" value="<?php echo esc_attr( $id ); ?>" <?php checked( in_array( $id, $allowed, true ) ); ?>> <?php echo esc_html( $label ); ?> <code><?php echo esc_html( $id ); ?></code></label><br>
											<?php endforeach; ?>
										</fieldset>
									</details>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<?php submit_button( __( 'Save connections', 'hlb-ability-registry-mcp' ) ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Connect guide: status checks and per-client setup.
	 *
	 * @return void
	 */
	protected function render_intro() {
		$endpoint = $this->settings->endpoint_url();
		$server   = $this->settings->server_slug();
		$provider = $this->oauth->provider();
		$pretty   = '' !== (string) get_option( 'permalink_structure' );
		$secure   = is_ssl() || 'local' === wp_get_environment_type();
		$checks   = [
			[
				class_exists( '\WP\MCP\Core\McpAdapter' ),
				__( 'MCP Adapter is active.', 'hlb-ability-registry-mcp' ),
				__( 'MCP Adapter is not active, so the endpoint is not live.', 'hlb-ability-registry-mcp' ),
			],
			[
				count( $this->settings->enabled_ids() ) > 0,
				/* translators: %d: number of abilities. */
				sprintf( _n( '%d ability is enabled.', '%d abilities are enabled.', count( $this->settings->enabled_ids() ), 'hlb-ability-registry-mcp' ), count( $this->settings->enabled_ids() ) ),
				__( 'No abilities are enabled, so the endpoint has no tools.', 'hlb-ability-registry-mcp' ),
			],
			[
				$secure,
				is_ssl() ? __( 'The site uses HTTPS.', 'hlb-ability-registry-mcp' ) : __( 'Local environment, so HTTPS is not required.', 'hlb-ability-registry-mcp' ),
				__( 'The site is not on HTTPS. Application Passwords and OAuth need it outside local environments.', 'hlb-ability-registry-mcp' ),
			],
			[
				null !== $provider,
				/* translators: %s: OAuth server plugin name. */
				$provider ? sprintf( __( 'OAuth sign-in is available through %s.', 'hlb-ability-registry-mcp' ), $provider->label() ) : '',
				__( 'No OAuth server plugin detected. Clients connect with Application Passwords; install an OAuth server plugin for clients that sign in with OAuth.', 'hlb-ability-registry-mcp' ),
			],
		];
		if ( $provider && ! $pretty ) {
			$checks[] = [ false, '', __( 'OAuth needs pretty permalinks (Settings → Permalinks), so the endpoint has its own path.', 'hlb-ability-registry-mcp' ) ];
		}
		$basic = 'printf \'%s\' \'USERNAME:APPLICATION PASSWORD\' | base64';
		?>
		<div class="card hlb-mcp-card hlb-mcp-connect">
			<h2 class="hlb-mcp-card__title"><?php esc_html_e( 'Connect a client', 'hlb-ability-registry-mcp' ); ?></h2>
			<p>
				<?php esc_html_e( 'Endpoint:', 'hlb-ability-registry-mcp' ); ?>
				<code><?php echo esc_html( $endpoint ); ?></code>
			</p>
			<ul class="hlb-mcp-checks">
				<?php foreach ( $checks as $check ) : ?>
					<li>
						<span class="dashicons <?php echo esc_attr( $check[0] ? 'dashicons-yes-alt' : 'dashicons-warning' ); ?>" aria-hidden="true"></span>
						<?php echo esc_html( $check[0] ? $check[1] : $check[2] ); ?>
					</li>
				<?php endforeach; ?>
				<?php if ( $provider && $pretty ) : ?>
					<li>
						<span class="dashicons dashicons-admin-links" aria-hidden="true"></span>
						<a href="<?php echo esc_url( $this->oauth->metadata_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'OAuth metadata for this endpoint', 'hlb-ability-registry-mcp' ); ?></a>
					</li>
				<?php endif; ?>
			</ul>

			<details>
				<summary><strong><?php esc_html_e( 'Claude (claude.ai and Claude Desktop)', 'hlb-ability-registry-mcp' ); ?></strong></summary>
				<p><?php esc_html_e( 'Add a custom connector in Claude\'s settings and paste the endpoint URL. With OAuth sign-in available, Claude sends you to this site to log in and approve access. Without it, use a client that can send an Authorization header, such as Claude Code.', 'hlb-ability-registry-mcp' ); ?></p>
			</details>

			<details>
				<summary><strong><?php esc_html_e( 'Claude Code', 'hlb-ability-registry-mcp' ); ?></strong></summary>
				<p><?php esc_html_e( 'With an Application Password (encode it first, see below):', 'hlb-ability-registry-mcp' ); ?></p>
				<pre class="hlb-mcp-snippet"><?php echo esc_html( 'claude mcp add --transport http ' . $server . ' ' . $endpoint . ' --header "Authorization: Basic BASE64_VALUE"' ); ?></pre>
				<?php if ( $provider ) : ?>
					<p><?php esc_html_e( 'With OAuth, leave out the header and run /mcp in Claude Code to sign in.', 'hlb-ability-registry-mcp' ); ?></p>
				<?php endif; ?>
			</details>

			<details>
				<summary><strong><?php esc_html_e( 'Clients that only sign in with OAuth', 'hlb-ability-registry-mcp' ); ?></strong></summary>
				<p><?php esc_html_e( 'Some clients, such as ChatGPT connectors, only support OAuth. They need an OAuth server plugin on this site; then add the endpoint URL as the connector URL.', 'hlb-ability-registry-mcp' ); ?></p>
			</details>

			<details>
				<summary><strong><?php esc_html_e( 'Other MCP clients', 'hlb-ability-registry-mcp' ); ?></strong></summary>
				<pre class="hlb-mcp-snippet">
				<?php
				echo esc_html( (string) wp_json_encode( [
					'mcpServers' => [
						$server => [
							'type' => 'http',
							'url' => $endpoint,
							'headers' => [ 'Authorization' => 'Basic BASE64_VALUE' ],
						],
					],
				], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
				?>
												</pre>
			</details>

			<details>
				<summary><strong><?php esc_html_e( 'Local site (WP-CLI)', 'hlb-ability-registry-mcp' ); ?></strong></summary>
				<pre class="hlb-mcp-snippet"><?php echo esc_html( 'wp --path=' . untrailingslashit( ABSPATH ) . ' --user=USERNAME mcp-adapter serve --server=' . $server ); ?></pre>
			</details>

			<p class="description">
				<?php
				printf(
					/* translators: 1: link to Application Passwords, 2: shell command. */
					esc_html__( 'Create an %1$s, then get BASE64_VALUE with: %2$s', 'hlb-ability-registry-mcp' ),
					'<a href="' . esc_url( admin_url( 'profile.php#application-passwords-section' ) ) . '">' . esc_html__( 'Application Password', 'hlb-ability-registry-mcp' ) . '</a>',
					'<code>' . esc_html( $basic ) . '</code>'
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Save rules for the listed connections.
	 *
	 * @return void
	 */
	public function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'hlb-ability-registry-mcp' ) );
		}
		check_admin_referer( self::ACTION );

		$known   = wp_list_pluck( $this->connections(), 'key' );
		$enabled = $this->settings->enabled_ids();

		// phpcs:ignore HM.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is validated against known keys and enabled ids below.
		$posted = isset( $_POST['hlb_conn'] ) ? (array) wp_unslash( $_POST['hlb_conn'] ) : [];

		foreach ( $posted as $row ) {
			$key = is_array( $row ) && isset( $row['key'] ) ? (string) $row['key'] : '';
			if ( ! in_array( $key, $known, true ) ) {
				continue;
			}
			$mode      = isset( $row['mode'] ) && 'custom' === $row['mode'] ? 'custom' : 'all';
			$abilities = isset( $row['abilities'] ) ? array_intersect( array_map( 'strval', (array) $row['abilities'] ), $enabled ) : [];
			Policy::save_rule( $key, $mode, $abilities );
		}

		wp_safe_redirect( add_query_arg( 'hlb_updated', '1', admin_url( 'options-general.php?page=' . self::SLUG ) ) );
		exit;
	}
}
