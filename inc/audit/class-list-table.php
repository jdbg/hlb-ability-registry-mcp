<?php
/**
 * Audit log list table.
 *
 * @package HLB\MCP
 */

namespace HLB\MCP\Audit;

defined( 'ABSPATH' ) || exit;

/**
 * Lists audit entries. Every value is escaped on output: client names, tool
 * names and error messages come from callers. Admin::render() loads the
 * WP_List_Table base class before this is used.
 */
class List_Table extends \WP_List_Table {

	const PER_PAGE = 50;

	/**
	 * Limit to one site, 0 for all sites.
	 *
	 * @var int
	 */
	private $blog_id;

	/**
	 * Constructor.
	 *
	 * @param int $blog_id Site to show, 0 for all.
	 */
	public function __construct( $blog_id ) {
		$this->blog_id = (int) $blog_id;
		parent::__construct(
			[
				'singular' => 'hlb-mcp-entry',
				'plural'   => 'hlb-mcp-entries',
				'ajax'     => false,
			]
		);
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		$columns = [
			'logged_at'  => __( 'Time', 'hlb-ability-registry-mcp' ),
			'site'       => __( 'Site', 'hlb-ability-registry-mcp' ),
			'user'       => __( 'User', 'hlb-ability-registry-mcp' ),
			'connection' => __( 'Connection', 'hlb-ability-registry-mcp' ),
			'ability'    => __( 'Ability', 'hlb-ability-registry-mcp' ),
			'status'     => __( 'Result', 'hlb-ability-registry-mcp' ),
			'duration'   => __( 'Duration', 'hlb-ability-registry-mcp' ),
			'ip'         => __( 'IP', 'hlb-ability-registry-mcp' ),
		];

		if ( $this->blog_id ) {
			unset( $columns['site'] );
		}
		return $columns;
	}

	/**
	 * Load the current page of entries.
	 *
	 * @return void
	 */
	public function prepare_items() {
		// phpcs:disable HM.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Recommended -- read-only list filters.
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:enable

		$result = Store::query(
			[
				'blog_id'  => $this->blog_id,
				'status'   => $status,
				'search'   => $search,
				'per_page' => self::PER_PAGE,
				'page'     => $this->get_pagenum(),
			]
		);

		$this->items           = $result['items'];
		$this->_column_headers = [ $this->get_columns(), [], [] ];
		$this->set_pagination_args(
			[
				'total_items' => $result['total'],
				'per_page'    => self::PER_PAGE,
			]
		);
	}

	/**
	 * Empty state.
	 *
	 * @return void
	 */
	public function no_items() {
		esc_html_e( 'No calls recorded yet.', 'hlb-ability-registry-mcp' );
	}

	/**
	 * Time column, in the site's timezone.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_logged_at( $item ) {
		return esc_html( get_date_from_gmt( $item['logged_at'], 'Y-m-d H:i:s' ) );
	}

	/**
	 * Site column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_site( $item ) {
		$site = get_site( (int) $item['blog_id'] );
		return $site ? esc_html( $site->domain . $site->path ) : esc_html( '#' . $item['blog_id'] );
	}

	/**
	 * User column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_user( $item ) {
		$user = $item['user_id'] ? get_userdata( (int) $item['user_id'] ) : false;
		if ( ! $user ) {
			return $item['user_id'] ? esc_html( '#' . $item['user_id'] ) : '&mdash;';
		}
		return esc_html( $user->user_login );
	}

	/**
	 * Connection column: type, name and the client that connected.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_connection( $item ) {
		$types = [
			'app_password' => __( 'Application Password', 'hlb-ability-registry-mcp' ),
			'oauth'        => __( 'OAuth', 'hlb-ability-registry-mcp' ),
			'cli'          => __( 'WP-CLI', 'hlb-ability-registry-mcp' ),
			'session'      => __( 'Logged-in session', 'hlb-ability-registry-mcp' ),
			'anonymous'    => __( 'Anonymous', 'hlb-ability-registry-mcp' ),
		];

		$out = esc_html( isset( $types[ $item['connection_type'] ] ) ? $types[ $item['connection_type'] ] : $item['connection_type'] );
		if ( '' !== $item['connection_label'] && 'cli' !== $item['connection_type'] ) {
			$out .= ': ' . esc_html( $item['connection_label'] );
		}
		if ( '' !== $item['client_name'] ) {
			$out .= '<br><span class="description">' . esc_html( $item['client_name'] ) . '</span>';
		}
		if ( '' !== $item['transport'] ) {
			$out .= '<br><span class="description">' . esc_html( $item['transport'] ) . '</span>';
		}
		return $out;
	}

	/**
	 * Ability column, with the stored input when there is one.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_ability( $item ) {
		$out = '<code>' . esc_html( $item['ability'] ) . '</code>';
		if ( ! empty( $item['input'] ) ) {
			$out .= '<details><summary>' . esc_html__( 'Input', 'hlb-ability-registry-mcp' ) . '</summary><pre class="hlb-mcp-input">' . esc_html( $item['input'] ) . '</pre></details>';
		}
		return $out;
	}

	/**
	 * Result column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_status( $item ) {
		$labels = [
			'success' => __( 'Success', 'hlb-ability-registry-mcp' ),
			'denied'  => __( 'Denied', 'hlb-ability-registry-mcp' ),
			'error'   => __( 'Error', 'hlb-ability-registry-mcp' ),
			'limited' => __( 'Rate limited', 'hlb-ability-registry-mcp' ),
			'preview' => __( 'Awaiting confirmation', 'hlb-ability-registry-mcp' ),
		];

		$out = '<span class="hlb-mcp-status hlb-mcp-status--' . esc_attr( $item['status'] ) . '">' . esc_html( isset( $labels[ $item['status'] ] ) ? $labels[ $item['status'] ] : $item['status'] ) . '</span>';
		$why = trim( $item['error_code'] . ' ' . $item['message'] );
		if ( '' !== $why ) {
			$out .= '<br><span class="description">' . esc_html( $why ) . '</span>';
		}
		return $out;
	}

	/**
	 * Duration column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_duration( $item ) {
		/* translators: %s: milliseconds. */
		return esc_html( sprintf( __( '%s ms', 'hlb-ability-registry-mcp' ), number_format_i18n( (int) $item['duration_ms'] ) ) );
	}

	/**
	 * IP column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_ip( $item ) {
		return '' === $item['ip'] ? '&mdash;' : esc_html( $item['ip'] );
	}

	/**
	 * Status filter links above the table.
	 *
	 * @return array
	 */
	protected function get_views() {
		// phpcs:ignore HM.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Recommended -- read-only list filter.
		$current = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$views   = [];
		$options = [
			''        => __( 'All', 'hlb-ability-registry-mcp' ),
			'success' => __( 'Success', 'hlb-ability-registry-mcp' ),
			'denied'  => __( 'Denied', 'hlb-ability-registry-mcp' ),
			'error'   => __( 'Error', 'hlb-ability-registry-mcp' ),
			'limited' => __( 'Rate limited', 'hlb-ability-registry-mcp' ),
			'preview' => __( 'Awaiting confirmation', 'hlb-ability-registry-mcp' ),
		];

		foreach ( $options as $status => $label ) {
			$url              = '' === $status ? remove_query_arg( [ 'status', 'paged' ] ) : add_query_arg( 'status', $status, remove_query_arg( 'paged' ) );
			$key           = '' === $status ? 'all' : $status;
			$views[ $key ] = sprintf(
				'<a href="%s"%s>%s</a>',
				esc_url( $url ),
				$current === $status ? ' class="current" aria-current="page"' : '',
				esc_html( $label )
			);
		}
		return $views;
	}
}
